<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RejectsDeletionWhenReferenced;
use App\Enums\PermissionCode;
use App\Http\Requests\Office\StoreOfficeRequest;
use App\Http\Requests\Office\UpdateOfficeRequest;
use App\Models\Office;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OfficeController extends Controller
{
    use RejectsDeletionWhenReferenced;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::OfficeView->value);

        // 自社への絞り込みはBelongsToCompanyのグローバルスコープが自動で行う。
        $query = Office::query();

        if ($code = trim((string) $request->query('code'))) {
            $query->where('code', 'like', "%{$code}%");
        }

        if ($name = trim((string) $request->query('name'))) {
            $query->where('name', 'like', "%{$name}%");
        }

        $query->activeStatus($request->query('status'));

        $offices = $query->orderBy('code')->paginate(20)->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($offices, $request)) {
            return $redirect;
        }

        return view('offices.index', ['offices' => $offices]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::OfficeCreate->value);

        return view('offices.form', ['office' => new Office()]);
    }

    public function store(StoreOfficeRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $office = new Office();
        $office->code = $data['code'];
        $office->name = $data['name'];
        $office->company_id = Auth::user()->company_id;
        $office->is_active = ! $request->boolean('is_inactive');
        $office->save();

        return redirect()->route('offices.show', $office)->with('status', '拠点を登録しました。');
    }

    public function show(Office $office): View
    {
        Gate::authorize(PermissionCode::OfficeView->value);

        return view('offices.show', [
            'office' => $office,
            'userCount' => $office->users()->count(),
            'warehouseCount' => $office->warehouses()->count(),
        ]);
    }

    public function edit(Office $office): View
    {
        Gate::authorize(PermissionCode::OfficeUpdate->value);

        return view('offices.form', ['office' => $office]);
    }

    public function update(UpdateOfficeRequest $request, Office $office): RedirectResponse
    {
        $data = $request->validated();

        $office->code = $data['code'];
        $office->name = $data['name'];
        $office->is_active = ! $request->boolean('is_inactive');
        $office->save();

        return redirect()->route('offices.show', $office)->with('status', '拠点を更新しました。');
    }

    public function destroy(Office $office): RedirectResponse
    {
        Gate::authorize(PermissionCode::OfficeDelete->value);

        // 参照しているユーザー・倉庫が残っている拠点は削除できない（参照先が失われるため）。
        $referenced = $this->referencedDeletionMessage('この拠点', [
            'ユーザー' => $office->users(),
            '倉庫' => $office->warehouses(),
        ], '所属を変更してから削除してください。');

        if ($referenced !== null) {
            return redirect()->route('offices.show', $office)->with('error', $referenced);
        }

        $office->delete();

        return redirect()->route('offices.index')->with('status', '拠点を削除しました。');
    }
}
