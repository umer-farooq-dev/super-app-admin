<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employees and their roles belong to the vendor and are assigned to one or more stores
 * (plan decisions #25, #26).
 *
 * vendor_employee_stores is the assignment. vendor_employees.store_id and employee_roles.store_id
 * become nullable and are kept as history; the data migration fills the pivot and
 * employee_roles.vendor_id from them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vendor_employee_stores')) {
            Schema::create('vendor_employee_stores', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_employee_id');
                $table->unsignedBigInteger('store_id')->index();
                $table->timestamps();

                $table->unique(['vendor_employee_id', 'store_id']);
            });
        }

        if (Schema::hasTable('employee_roles') && ! Schema::hasColumn('employee_roles', 'vendor_id')) {
            Schema::table('employee_roles', function (Blueprint $table) {
                $table->unsignedBigInteger('vendor_id')->nullable()->index();
            });
        }

        if (Schema::hasTable('vendor_employees') && Schema::hasColumn('vendor_employees', 'store_id')) {
            Schema::table('vendor_employees', function (Blueprint $table) {
                $table->unsignedBigInteger('store_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_employee_stores');

        if (Schema::hasTable('employee_roles') && Schema::hasColumn('employee_roles', 'vendor_id')) {
            Schema::table('employee_roles', function (Blueprint $table) {
                $table->dropColumn('vendor_id');
            });
        }

        // vendor_employees.store_id is left nullable on the way down: rows created after the
        // upgrade may carry no store, and forcing NOT NULL back would fail on them.
    }
};
