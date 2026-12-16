<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\EndUser;
use Illuminate\Http\Request;

/**
 * Danh sách End User (EU) – tách riêng khỏi Khách hàng (Partner).
 * Dùng chung quyền của module Khách hàng.
 */
class EndUserController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Customer::class);

        $query = EndUser::query()->search($request->input('search'));

        if ($request->filled('province')) {
            $query->where('province', $request->province);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $endUsers = $query->withCount(['projects', 'sales'])
            ->with('creator:id,name')
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        $provinces = EndUser::whereNotNull('province')->where('province', '!=', '')
            ->distinct()->orderBy('province')->pluck('province');

        return view('end-users.index', compact('endUsers', 'provinces'));
    }

    public function create()
    {
        $this->authorize('create', Customer::class);

        return view('end-users.form', ['endUser' => new EndUser(), 'industries' => ProjectController::INDUSTRIES]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Customer::class);

        $data = $this->validated($request);
        $taxKey = EndUser::normalizeTaxCode($data['tax_code'] ?? null);
        if ($taxKey && ($dup = EndUser::where('tax_key', $taxKey)->first())) {
            return back()->withInput()->withErrors([
                'tax_code' => "MST/Website này đã có trong danh sách EU: {$dup->name}.",
            ]);
        }

        $data['created_by'] = auth()->id();
        $endUser = EndUser::create($data);

        return redirect()->route('end-users.show', $endUser)->with('success', 'Đã thêm End User.');
    }

    public function show(EndUser $endUser)
    {
        $this->authorize('viewAny', Customer::class);

        $projects = $endUser->projects()
            ->with(['customer:id,name', 'manager:id,name', 'vendor:id,name'])
            ->latest()
            ->get();

        $sales = $endUser->sales()
            ->with(['customer:id,name', 'project:id,code,name'])
            ->latest('date')
            ->get();

        return view('end-users.show', [
            'endUser' => $endUser->load('creator:id,name'),
            'projects' => $projects,
            'sales' => $sales,
            'industries' => ProjectController::INDUSTRIES,
        ]);
    }

    public function edit(EndUser $endUser)
    {
        $this->authorize('update', new Customer());

        return view('end-users.form', ['endUser' => $endUser, 'industries' => ProjectController::INDUSTRIES]);
    }

    public function update(Request $request, EndUser $endUser)
    {
        $this->authorize('update', new Customer());

        $data = $this->validated($request);
        $taxKey = EndUser::normalizeTaxCode($data['tax_code'] ?? null);
        if ($taxKey && ($dup = EndUser::where('tax_key', $taxKey)->whereKeyNot($endUser->id)->first())) {
            return back()->withInput()->withErrors([
                'tax_code' => "MST/Website này đã có trong danh sách EU: {$dup->name}.",
            ]);
        }

        $endUser->update($data);

        return redirect()->route('end-users.show', $endUser)->with('success', 'Đã cập nhật End User.');
    }

    public function destroy(EndUser $endUser)
    {
        $this->authorize('delete', new Customer());

        $linked = $endUser->projects()->count() + $endUser->sales()->count();
        if ($linked > 0) {
            return back()->with('error', 'End User đang liên kết với dự án / đơn bán, không thể xóa.');
        }

        $endUser->delete();

        return redirect()->route('end-users.index')->with('success', 'Đã xóa End User.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:500'],
            'name_en' => ['nullable', 'string', 'max:500'],
            'abbr' => ['nullable', 'string', 'max:100'],
            'tax_code' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'industry' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_position' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string'],
        ], [], [
            'name' => 'Tên tiếng Việt',
            'name_en' => 'Tên tiếng Anh',
            'abbr' => 'Tên viết tắt',
            'tax_code' => 'MST / Website',
            'province' => 'Tỉnh / Thành phố',
            'industry' => 'Ngành nghề',
            'address' => 'Địa chỉ',
            'contact_name' => 'Người liên hệ',
            'contact_position' => 'Chức danh',
            'contact_phone' => 'SĐT',
            'contact_email' => 'Email',
        ]);
    }
}
