<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RejectsDeletionWhenReferenced;
use App\Enums\PermissionCode;
use App\Http\Requests\Company\StoreCompanyRequest;
use App\Http\Requests\Company\UpdateCompanyRequest;
use App\Models\Company;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 会社マスタ。companiesはcompany_id列を持たずBelongsToCompanyが効かないため、
 * 参照範囲の制御をこのコントローラー内だけで行う。
 *
 * - company.manage_all を持つ: 全会社の一覧・作成・参照・編集・削除ができる
 * - 持たない: 自社1件のみ。参照は company.view、編集は company.manage が必要
 *
 * この例外的な絞り込みを他のマスタへ波及させないこと（他は use BelongsToCompany; で足りる）。
 */
class CompanyController extends Controller
{
    use RejectsDeletionWhenReferenced;

    /**
     * 全会社の一覧。自社1件しか扱えないユーザーは、そもそもこの画面を使わない
     * （ヘッダーのリンクは自社の詳細画面へ向ける）。
     */
    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::CompanyManageAll->value);

        $query = Company::query();

        if ($code = trim((string) $request->query('code'))) {
            $query->where('code', 'like', "%{$code}%");
        }

        if ($name = trim((string) $request->query('name'))) {
            $query->where('name', 'like', "%{$name}%");
        }

        if ($request->filled('is_group_company')) {
            $query->where('is_group_company', $request->query('is_group_company') === '1');
        }

        $query->activeStatus($request->query('status'));

        $companies = $query->orderBy('code')->paginate(20)->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($companies, $request)) {
            return $redirect;
        }

        return view('companies.index', ['companies' => $companies]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::CompanyManageAll->value);

        return view('companies.form', ['company' => new Company()]);
    }

    public function store(StoreCompanyRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $company = new Company();
        $company->code = $data['code'];
        $company->name = $data['name'];
        $company->is_group_company = $request->boolean('is_group_company');
        $company->is_active = ! $request->boolean('is_inactive');
        $company->save();

        return redirect()->route('companies.show', $company)->with('status', '会社を登録しました。');
    }

    public function show(Company $company): View
    {
        $this->authorizeView($company);

        return view('companies.show', [
            'company' => $company,
            'canEdit' => $this->canEdit($company),
        ]);
    }

    public function edit(Company $company): View
    {
        if (! $this->canEdit($company)) {
            abort(403);
        }

        return view('companies.form', ['company' => $company]);
    }

    public function update(UpdateCompanyRequest $request, Company $company): RedirectResponse
    {
        $data = $request->validated();

        $company->code = $data['code'];
        $company->name = $data['name'];
        $company->is_group_company = $request->boolean('is_group_company');
        $company->is_active = ! $request->boolean('is_inactive');
        $company->save();

        return redirect()->route('companies.show', $company)->with('status', '会社を更新しました。');
    }

    public function destroy(Company $company): RedirectResponse
    {
        Gate::authorize(PermissionCode::CompanyManageAll->value);

        // 自社を削除すると、自分を含む所属ユーザー全員が参照先を失うため禁止する
        // （001の「自分自身は削除できない」と同じ考え方）。
        if ($company->getKey() === Auth::user()->company_id) {
            return redirect()->route('companies.show', $company)
                ->with('error', 'ログイン中のユーザーが所属する会社は削除できません。');
        }

        // 所属するユーザー・拠点・倉庫が残っている会社は削除できない。
        // 対象は他社であり、User/Office/Warehouseのグローバルスコープでは数えられないため外す。
        $referenced = $this->referencedDeletionMessage('この会社', [
            'ユーザー' => $company->users()->withoutGlobalScope('company'),
            '拠点' => $company->offices()->withoutGlobalScope('company'),
            '倉庫' => $company->warehouses()->withoutGlobalScope('company'),
        ]);

        if ($referenced !== null) {
            return redirect()->route('companies.show', $company)->with('error', $referenced);
        }

        $company->delete();

        return redirect()->route('companies.index')->with('status', '会社を削除しました。');
    }

    /**
     * 参照可否。自社はcompany.view、他社はcompany.manage_allを要求する。
     */
    private function authorizeView(Company $company): void
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user->can(PermissionCode::CompanyManageAll->value)) {
            return;
        }

        if ($company->getKey() === $user->company_id && $user->can(PermissionCode::CompanyView->value)) {
            return;
        }

        abort(403);
    }

    /**
     * 編集可否。自社はcompany.manage、他社はcompany.manage_allを要求する。
     */
    private function canEdit(Company $company): bool
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user->can(PermissionCode::CompanyManageAll->value)) {
            return true;
        }

        return $company->getKey() === $user->company_id
            && $user->can(PermissionCode::CompanyManage->value);
    }
}
