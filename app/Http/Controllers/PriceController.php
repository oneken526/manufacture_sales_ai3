<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\Price\StorePriceRequest;
use App\Http\Requests\Price\UpdatePriceRequest;
use App\Models\Customer;
use App\Models\Price;
use App\Models\Product;
use App\Services\PriceListBuilder;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PriceController extends Controller
{
    public function __construct(
        private readonly PriceListBuilder $priceListBuilder,
    ) {}

    /**
     * 価格の一覧。同じ商品の価格が離れた位置に散らばると読みにくいため、商品ごとにまとめて表示する。
     *
     * そのためページネーションの単位は価格レコードではなく商品。1商品にぶら下がる価格は
     * ページ内に必ず揃う（グループがページ境界で分断されない）。
     * 各商品には得意先ごとに基準日の単価を1行だけ出す。行の選び方は PriceListBuilder に置く。
     */
    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::PriceView->value);

        // 'shared' は全得意先共通価格（customer_idがNULL）だけを見るための特別な値。
        $productsWithPrices = $this->priceListBuilder->paginate(
            (string) $request->query('customer_id'),
            $request->filled('product_id') ? (string) $request->query('product_id') : null,
            $request->filled('effective_on') ? (string) $request->query('effective_on') : null,
        );

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($productsWithPrices, $request)) {
            return $redirect;
        }

        return view('prices.index', [
            'productsWithPrices' => $productsWithPrices,
            // 表示中のページに含まれる価格の件数（ページネーションの単位は商品のため別途数える）。
            'priceCountInPage' => $productsWithPrices->sum(fn (Product $product) => $product->prices->count()),
            'customers' => Customer::orderBy('code')->get(),
            'products' => Product::orderBy('code')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize(PermissionCode::PriceCreate->value);

        return view('prices.form', [
            'price' => new Price(),
            'customers' => Customer::selectable()->orderBy('code')->get(),
            'products' => Product::selectable()->orderBy('code')->get(),
            // すでに価格がある得意先・商品で止めたとき、その価格の編集画面へのリンクを出す（2026-11-07 ユーザー判断）。
            'existingPriceId' => $this->existingPriceId($request),
        ]);
    }

    /**
     * 新規登録。無期限で1件登録する（すでに価格がある得意先・商品は StorePriceRequest が止める）。
     */
    public function store(StorePriceRequest $request): RedirectResponse
    {
        $price = new Price();
        $this->fillFromRequest($price, $request);
        $price->company_id = Auth::user()->company_id;
        $price->save();

        return redirect()->route('prices.show', $price)->with('status', '価格を登録しました。');
    }

    /**
     * 価格の詳細。どの価格の ID で開いても、同じ得意先・商品の価格のまとまりを表示する（2026-11-07 ユーザー判断）。
     * 終わったものも含めて全期間を並べ、今日の基準で一覧に出る行（今使われる単価）に印を付ける。
     */
    public function show(Price $price): View
    {
        Gate::authorize(PermissionCode::PriceView->value);

        $samePrices = $this->group($price);
        $shownRow = $this->priceListBuilder->shownRow($samePrices);

        return view('prices.show', [
            'price' => $price->load(['customer', 'product']),
            'samePrices' => $samePrices,
            'shownRowId' => $shownRow?->getKey(),
            // 今日に有効な行なら「適用中」、まだ始まっていない行なら「次に適用」（一覧と同じ決め方）。
            'shownRowStarted' => $shownRow !== null && $shownRow->valid_from->toDateString() <= now()->toDateString(),
        ]);
    }

    /**
     * 同じ得意先・商品の価格を表の行でまとめて直す画面（2026-11-07 ユーザー判断）。
     */
    public function edit(Price $price): View
    {
        Gate::authorize(PermissionCode::PriceUpdate->value);

        return view('prices.edit', [
            'price' => $price->load(['customer', 'product']),
            'samePrices' => $this->group($price),
        ]);
    }

    /**
     * まとめての保存。1つのトランザクションで、ID のある行は変わっていれば更新し、ID の無い行は作り、
     * 送られてこなかった既存の行は削除する。履歴（h_prices）を今のモデルのイベントで残すため、1件ずつ save・delete する。
     * 適用終了日は画面から受け取らず、残す行の開始日から決める（Price::chainValidTo。2026-11-07 ユーザー判断）。
     * 行を1つも残さなかったときは、この得意先・商品の価格をすべて削除して一覧へ戻る。
     */
    public function update(UpdatePriceRequest $request, Price $price): RedirectResponse
    {
        $group = $this->group($price)->keyBy('id');
        $rows = $request->validated('prices');
        // 行のキーのまま開始日を渡す（array_column はキーを振り直すため使わない）。
        $validTos = Price::chainValidTo(array_map(fn (array $row) => (string) $row['valid_from'], $rows));

        $keptIds = DB::transaction(function () use ($group, $rows, $validTos, $price): array {
            $keptIds = [];

            foreach ($rows as $index => $row) {
                $target = isset($row['id']) ? $group->get((int) $row['id']) : null;

                if ($target === null) {
                    // 新しい行は、編集の入口にした価格と同じ会社・得意先・商品で作る。優先順位は得意先の有無から決める。
                    $target = new Price();
                    $target->company_id = $price->company_id;
                    $target->customer_id = $price->customer_id;
                    $target->product_id = $price->product_id;
                    $target->priority = Price::priorityFor($price->customer_id);
                }

                $target->unit_price = $row['unit_price'];
                $target->valid_from = $row['valid_from'];
                $target->valid_to = $validTos[$index];
                // 変わっていない既存の行は save() しても更新されず、履歴も増えない。
                $target->save();

                $keptIds[] = $target->getKey();
            }

            foreach ($group as $id => $existing) {
                if (! in_array($id, $keptIds, true)) {
                    $existing->delete();
                }
            }

            return $keptIds;
        });

        if ($keptIds === []) {
            return redirect()->route('prices.index')->with('status', '価格を削除しました。');
        }

        // 入口にした価格を消したときは、残った価格の詳細へ戻る（どの価格で開いても同じまとまりを表示する）。
        $shown = in_array($price->getKey(), $keptIds, true) ? $price : Price::findOrFail($keptIds[0]);

        return redirect()->route('prices.show', $shown)->with('status', '価格を更新しました。');
    }

    /**
     * 入力値をモデルへ移す（新規登録）。fillは使わず1項目ずつ明示代入する。
     * priorityは画面から入力させず、得意先の指定有無から自動で決める（spec S5）。
     */
    private function fillFromRequest(Price $price, StorePriceRequest $request): void
    {
        $data = $request->validated();

        $price->customer_id = $data['customer_id'] ?? null;
        $price->product_id = $data['product_id'];
        $price->unit_price = $data['unit_price'];
        $price->valid_from = $data['valid_from'];
        // 新規登録は無期限（同じ得意先・商品の価格がまだ無いため、いちばん新しい価格になる）。
        $price->valid_to = null;
        $price->priority = Price::priorityFor($price->customer_id);
    }

    /**
     * 同じ会社・得意先・商品の価格（全期間）。適用開始日の新しい順 → 後から登録した順。
     *
     * @return Collection<int, Price>
     */
    private function group(Price $price): Collection
    {
        return Price::query()
            ->sameTargetAs($price)
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * 新規登録で止めた得意先・商品（入力エラーで戻ったときの値）に、すでにある価格の ID。無ければ null。
     */
    private function existingPriceId(Request $request): ?int
    {
        $productId = $request->old('product_id');

        if (! is_numeric($productId)) {
            return null;
        }

        $customerId = $request->old('customer_id');
        $customerId = is_numeric($customerId) ? (int) $customerId : null;
        $id = Price::query()->forTarget($customerId, (int) $productId)->value('id');

        return $id === null ? null : (int) $id;
    }
}
