<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name');
            $table->unsignedInteger('sequence')->default(10);
            $table->unsignedInteger('default_crew_size')->default(2);
            $table->json('constants')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trade_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 80);
            $table->string('name');
            $table->string('unit', 10);
            $table->decimal('pack_size', 14, 4)->default(1);
            $table->string('pack_label')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('labor_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trade_id')->constrained()->cascadeOnDelete();
            $table->string('code', 80);
            $table->string('name');
            $table->string('unit', 10);
            $table->decimal('hours_per_unit', 14, 4);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('price_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->string('status', 20)->default('preview');
            $table->date('valid_from');
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_ok')->default(0);
            $table->unsignedInteger('rows_error')->default(0);
            $table->json('errors')->nullable();
            $table->json('rows')->nullable();
            $table->timestamps();
        });

        Schema::create('prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('priceable_type', 20);
            $table->unsignedBigInteger('priceable_id');
            $table->decimal('price', 14, 2);
            $table->date('valid_from');
            $table->string('source', 20)->default('manual');
            $table->foreignId('import_id')->nullable()->constrained('price_imports')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['priceable_type', 'priceable_id', 'valid_from']);
        });

        Schema::create('work_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trade_id')->constrained()->cascadeOnDelete();
            $table->string('code', 100);
            $table->string('name');
            $table->text('description_template')->nullable();
            $table->string('measure_unit', 10);
            $table->string('quantity_formula');
            $table->json('parameters')->nullable();
            $table->json('keywords')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('consumption_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_item_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->foreignId('material_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('labor_task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('formula');
            $table->decimal('waste_pct', 6, 2)->default(0);
            $table->string('condition')->nullable();
            $table->string('explanation_template')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumption_rules');
        Schema::dropIfExists('work_items');
        Schema::dropIfExists('prices');
        Schema::dropIfExists('price_imports');
        Schema::dropIfExists('labor_tasks');
        Schema::dropIfExists('materials');
        Schema::dropIfExists('trades');
    }
};
