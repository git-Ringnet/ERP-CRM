<?php

namespace App\Models;

use App\Traits\HasRoles;
use App\Traits\HasPermissions;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Builder;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, LogsActivity, HasRoles, HasPermissions;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'employee_code',
        'birth_date',
        'phone',
        'address',
        'id_card',
        'department',
        'position',
        'join_date',
        'salary',
        'bank_account',
        'bank_name',
        'status',
        'is_locked',
        'is_hidden',
        'note',
        'avatar',
        'timekeeping_type',
        'work_location_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'birth_date' => 'date',
        'join_date' => 'date',
        'salary' => 'decimal:2',
        'is_locked' => 'boolean',
        'is_hidden' => 'boolean',
    ];

    /**
     * Scope to filter out hidden administrative accounts from general listings
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_hidden', false);
    }

    /**
     * Scope for searching employees by name, code, email, or phone
     * Requirements: 3.9
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (empty($search)) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
              ->orWhere('employee_code', 'like', "%{$search}%")
              ->orWhere('email', 'like', "%{$search}%")
              ->orWhere('phone', 'like', "%{$search}%");
        });
    }

    /**
     * Scope for filtering employees by department
     * Requirements: 3.10
     */
    public function scopeFilterByDepartment(Builder $query, ?string $department): Builder
    {
        if (empty($department)) {
            return $query;
        }

        return $query->where('department', $department);
    }

    /**
     * Scope for filtering employees by status
     * Requirements: 3.10
     */
    public function scopeFilterByStatus(Builder $query, ?string $status): Builder
    {
        if (empty($status)) {
            return $query;
        }

        return $query->where('status', $status);
    }

    /**
     * Scope for querying users who have specific permission(s) or super_admin.
     */
    public function scopeWithPermission(Builder $query, string|array $permissions): Builder
    {
        $permissions = (array) $permissions;
        return $query->where(function ($q) use ($permissions) {
            $q->whereHas('roles.permissions', function ($pq) use ($permissions) {
                $pq->whereIn('slug', $permissions);
            })
            ->orWhereHas('directPermissions', function ($pq) use ($permissions) {
                $pq->whereIn('slug', $permissions);
            })
            ->orWhereHas('roles', function ($rq) {
                $rq->where('slug', 'super_admin');
            });
        });
    }

    /**
     * Tài sản / dụng cụ được cấp phát cho nhân viên này.
     */
    public function assetAssignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\EmployeeAssetAssignment::class, 'user_id');
    }

    /**
     * Các nhóm mà người dùng này là thành viên
     */
    public function userGroups(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\UserGroup::class, 'user_group_members', 'user_id', 'user_group_id')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Các nhóm mà người dùng này là Team Lead
     */
    public function leadingGroups(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\UserGroup::class, 'leader_id');
    }

    /**
     * Lấy danh sách ID các thành viên thuộc các nhóm mà User này đang làm Lead
     */
    public function getLeadGroupMemberIds(): array
    {
        $groupIds = $this->leadingGroups()->where('status', 'active')->pluck('id')->toArray();
        
        $memberLeaderGroupIds = \Illuminate\Support\Facades\DB::table('user_group_members')
            ->join('user_groups', 'user_groups.id', '=', 'user_group_members.user_group_id')
            ->where('user_groups.status', 'active')
            ->where('user_group_members.user_id', $this->id)
            ->where('user_group_members.role', 'leader')
            ->pluck('user_group_members.user_group_id')
            ->toArray();

        $allLeadingGroupIds = array_unique(array_merge($groupIds, $memberLeaderGroupIds));

        if (empty($allLeadingGroupIds)) {
            return [$this->id];
        }

        $memberIds = \Illuminate\Support\Facades\DB::table('user_group_members')
            ->whereIn('user_group_id', $allLeadingGroupIds)
            ->pluck('user_id')
            ->toArray();

        return array_values(array_unique(array_merge([$this->id], $memberIds)));
    }

    /**
     * PM Team (tiếp nhận ĐKDA Non-FTN): gán role pm_staff, hoặc phòng ban cũ 'PM' / 'PM Team'.
     */
    public function isPmTeam(): bool
    {
        return in_array($this->department, ['PM', 'PM Team'], true) || $this->hasRole('pm_staff');
    }

    /**
     * Check if user is allowed to view sales commercial prices (selling price, quotation totals, margins).
     * Project Registration / PM / PO team members cannot view sales prices unless they are Admin, BOD, or Sales.
     */
    public function canViewCommercialPrice(?int $creatorId = null): bool
    {
        if ($this->hasAnyRole(['super_admin', 'admin', 'director', 'accountant', 'sales_manager', 'sales_staff'])) {
            return true;
        }

        if ($creatorId && $this->id === $creatorId) {
            return true;
        }

        if (in_array($this->department, ['PM', 'PO', 'PM Team', 'PO Team']) || $this->hasAnyRole(['purchase_manager', 'purchase_staff', 'pm_staff'])) {
            return false;
        }

        return true;
    }

    public function activeAssets(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\EmployeeAssetAssignment::class, 'user_id')
                    ->where('status', 'active');
    }

    /**
     * Kỹ năng của nhân viên (Skillset).
     */
    public function employeeSkills(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeeSkill::class, 'user_id');
    }

    /**
     * Lịch sử chấm công.
     */
    public function attendances(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Attendance::class, 'user_id');
    }

    /**
     * Chi tiết các kỳ lương.
     */
    public function payrollItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PayrollItem::class, 'user_id');
    }

    /**
     * Cấu hình phụ cấp/khấu trừ riêng.
     */
    public function employeeSalaryComponents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EmployeeSalaryComponent::class, 'user_id');
    }

    /**
     * Địa điểm làm việc của nhân viên.
     */
    public function workLocation(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(WorkLocation::class, 'work_location_id');
    }

    /**
     * Khách hàng được giao cho nhân viên này quản lý (AM).
     */
    public function customers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Customer::class, 'am');
    }

    /**
     * Cơ hội được giao cho nhân viên này phụ trách.
     */
    public function opportunities(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Opportunity::class, 'assigned_to');
    }

    /**
     * Đơn hàng bán do nhân viên này chốt.
     */
    public function sales(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Sale::class, 'user_id');
    }

    /**
     * Dự án nhân viên theo dõi / tham gia.
     */
    public function followedProjects(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_followers', 'user_id', 'project_id')->withTimestamps();
    }

    /** Phòng ban / Team trong module Giao việc */
    public function orgDepartment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Department::class, 'org_department_id');
    }

    /** Cấp trên trực tiếp (Line Manager) */
    public function lineManager(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'line_manager_id');
    }

    public function directReports(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class, 'line_manager_id');
    }

    /** Đơn vị mà người này làm Leader */
    public function ledDepartments(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'department_leaders')->withTimestamps();
    }
}
