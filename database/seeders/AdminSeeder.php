<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // إنشاء حساب مدير رئيسي افتراضي
        Admin::create([
            'name' => 'Admin',
            'email' => 'admin@admin.com',
            'password' => Hash::make('12345678'),
            'phone' => '0500000000',
            'status' => 'active',
        ]);

        // يمكن إضافة المزيد من المديرين هنا حسب الحاجة
        Admin::create([
            'name' => 'Super Admin',
            'email' => 'super.admin@example.com',
            'password' => Hash::make('12345678'),
            'phone' => '0500000001',
            'status' => 'active',
        ]);
    }
}
