<?php

use App\Models\Company;
use App\Services\CompanyContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Hr\Support\DefaultLeaveTypes;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('address', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('facility_buildings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facility_site_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20)->nullable();
            $table->string('name', 150);
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('floors')->default(1);
            $table->unsignedSmallInteger('year_built')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('facility_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facility_building_id')->constrained()->cascadeOnDelete();
            $table->string('floor', 20)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('name', 150);
            $table->string('type', 20)->default('office');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('facility_work_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('facility_building_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('facility_room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location', 255)->nullable();
            $table->string('category', 20);
            $table->string('priority', 10)->default('normal');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->json('photos')->nullable();
            $table->string('status', 15)->default('open');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('due_at')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('assigned_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->text('findings')->nullable();
            $table->decimal('estimate', 18, 2)->default(0);
            $table->foreignId('budget_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_requisition_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->text('completion_notes')->nullable();
            $table->decimal('labour_hours', 8, 2)->nullable();
            $table->decimal('contractor_cost', 18, 2)->nullable();
            $table->string('invoice_reference', 60)->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('feedback')->nullable();
            $table->unsignedSmallInteger('reopened')->default(0);
            $table->text('decision_comment')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('facility_work_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_work_order_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('parts');
            $table->string('description', 255);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_cost', 18, 2);
            $table->decimal('amount', 18, 2);
            $table->timestamps();
        });

        Schema::create('facility_part_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_requisition_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        if (DB::table('erp_modules')->exists() && ! DB::table('erp_modules')->where('slug', 'facilities')->exists()) {
            DB::table('erp_modules')->insert(['slug' => 'facilities', 'name' => 'Facilities', 'description' => 'Sites, buildings and rooms; fault reports, work orders and the maintenance help desk.',
                'icon' => 'bi-building-gear', 'color' => 'secondary', 'route_name' => 'facilities.dashboard', 'category' => 'Operations', 'sort_order' => 55, 'is_core' => false, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (Company::pluck('id') as $companyId) {
            app(CompanyContext::class)->run($companyId, fn () => DefaultLeaveTypes::facilities());
        }
    }

    public function down(): void
    {
        foreach (['facility_part_requests', 'facility_work_order_lines', 'facility_work_orders', 'facility_rooms', 'facility_buildings', 'facility_sites'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('erp_modules')->where('slug', 'facilities')->delete();
    }
};
