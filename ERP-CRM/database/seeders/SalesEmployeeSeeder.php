<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class SalesEmployeeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = Carbon::now();

        // Retrieve admin user ID for assigned_by reference
        $admin = User::where('email', 'admin@erp.com')->first();
        $adminId = $admin ? $admin->id : 1;

        $employees = [
            [
                'stt' => 4,
                'employee_code' => 'NV004',
                'name' => 'Nhân viên 4',
                'position' => 'Sales Director',
                'department' => 'BU1',
                'email' => 'nhanvien4@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_manager',
            ],
            [
                'stt' => 5,
                'employee_code' => 'NV005',
                'name' => 'Nhân viên 5',
                'position' => "Sales Director's Assistant",
                'department' => 'BU1',
                'email' => 'nhanvien5@abc.example',
                'gender' => 'Female',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 6,
                'employee_code' => 'NV006',
                'name' => 'Nhân viên 6',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien6@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 7,
                'employee_code' => 'NV007',
                'name' => 'Nhân viên 7',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien7@abc.example',
                'gender' => 'Female',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 8,
                'employee_code' => 'NV008',
                'name' => 'Nhân viên 8',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien8@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 9,
                'employee_code' => 'NV009',
                'name' => 'Nhân viên 9',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien9@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 10,
                'employee_code' => 'NV010',
                'name' => 'Nhân viên 10',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien10@abc.example',
                'gender' => 'Female',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 11,
                'employee_code' => 'NV011',
                'name' => 'Nhân viên 11',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien11@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 12,
                'employee_code' => 'NV012',
                'name' => 'Nhân viên 12',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien12@abc.example',
                'gender' => 'Female',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 13,
                'employee_code' => 'NV013',
                'name' => 'Nhân viên 13',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien13@abc.example',
                'gender' => 'Female',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 14,
                'employee_code' => 'NV014',
                'name' => 'Nhân viên 14',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien14@abc.example',
                'gender' => 'Female',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 15,
                'employee_code' => 'NV015',
                'name' => 'Nhân viên 15',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien15@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 16,
                'employee_code' => 'NV016',
                'name' => 'Nhân viên 16',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien16@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 18,
                'employee_code' => 'NV018',
                'name' => 'Nhân viên 18',
                'position' => 'Account Manager',
                'department' => 'BU1',
                'email' => 'nhanvien18@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 19,
                'employee_code' => 'NV019',
                'name' => 'Nhân viên 19',
                'position' => 'Branch Manager Hanoi',
                'department' => 'BU2',
                'email' => 'nhanvien19@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_manager',
            ],
            [
                'stt' => 20,
                'employee_code' => 'NV020',
                'name' => 'Nhân viên 20',
                'position' => 'Project Sales Manager HCM',
                'department' => 'BU2',
                'email' => 'nhanvien20@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_manager',
            ],
            [
                'stt' => 21,
                'employee_code' => 'NV021',
                'name' => 'Nhân viên 21',
                'position' => 'Account Manager',
                'department' => 'BU2',
                'email' => 'nhanvien21@abc.example',
                'gender' => 'Female',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 22,
                'employee_code' => 'NV022',
                'name' => 'Nhân viên 22',
                'position' => 'Account Manager',
                'department' => 'BU2',
                'email' => 'nhanvien22@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 23,
                'employee_code' => 'NV023',
                'name' => 'Nhân viên 23',
                'position' => 'Account Manager',
                'department' => 'BU3',
                'email' => 'nhanvien23@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 24,
                'employee_code' => 'NV024',
                'name' => 'Nhân viên 24',
                'position' => 'Account Manager',
                'department' => 'BU3',
                'email' => 'nhanvien24@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 25,
                'employee_code' => 'NV025',
                'name' => 'Nhân viên 25',
                'position' => 'Account Manager',
                'department' => 'BU3',
                'email' => 'nhanvien25@abc.example',
                'gender' => 'Male',
                'role_slug' => 'sales_staff',
            ],
            [
                'stt' => 26,
                'employee_code' => 'NV026',
                'name' => 'Nhân viên 26',
                'position' => 'Sales Admin',
                'department' => 'BU3',
                'email' => 'nhanvien26@abc.example',
                'gender' => 'Female',
                'role_slug' => 'order_management',
            ],
            [
                'stt' => 27,
                'employee_code' => 'NV027',
                'name' => 'Nhân viên 27',
                'position' => 'Account Manager',
                'department' => 'BU3',
                'email' => 'nhanvien27@abc.example',
                'gender' => 'Female',
                'role_slug' => 'sales_staff',
            ],
        ];

        foreach ($employees as $item) {
            $email = trim($item['email']);
            $roleSlug = $item['role_slug'];

            $user = User::where('employee_code', $item['employee_code'])
                ->orWhere('email', $email)
                ->orWhere('email', strtolower($email))
                ->first();

            $userData = [
                'employee_code' => $item['employee_code'],
                'name' => $item['name'],
                'email' => $email,
                'password' => Hash::make($email),
                'department' => $item['department'],
                'position' => $item['position'],
                'status' => 'active',
                'join_date' => $now,
            ];

            if ($user) {
                $user->update($userData);
            } else {
                $user = User::create($userData);
            }

            // Sync single role to guarantee clean role mapping
            $role = Role::where('slug', $roleSlug)->first();
            if ($role) {
                $user->roles()->sync([$role->id => [
                    'assigned_by' => $adminId,
                    'assigned_at' => $now,
                ]]);
            }
        }
    }
}
