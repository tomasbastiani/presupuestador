<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 40);
            $table->string('title')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('parent_quote_id')->nullable()->constrained('quotes')->nullOnDelete();
            $table->longText('source_text')->nullable();
            $table->string('source_pdf_path')->nullable();
            $table->date('price_date');
            $table->date('valid_until')->nullable();
            $table->decimal('margin_pct', 6, 2);
            $table->decimal('iva_pct', 6, 2);
            $table->decimal('subtotal_materials', 14, 2)->default(0);
            $table->decimal('subtotal_labor', 14, 2)->default(0);
            $table->decimal('subtotal_other', 14, 2)->default(0);
            $table->decimal('cost_total', 14, 2)->default(0);
            $table->decimal('margin_amount', 14, 2)->default(0);
            $table->decimal('net_total', 14, 2)->default(0);
            $table->decimal('iva_amount', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('labor_hours_total', 14, 4)->default(0);
            $table->unsignedInteger('estimated_days')->default(0);
            $table->string('pdf_detail_level', 20)->default('summary');
            $table->text('technical_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('ai_driver', 20)->nullable();
            $table->unsignedInteger('ai_tokens_in')->nullable();
            $table->unsignedInteger('ai_tokens_out')->nullable();
            $table->decimal('ai_cost_usd', 10, 6)->nullable();
            $table->string('generated_pdf_path')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'number', 'version']);
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_item_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->json('parameters')->nullable();
            $table->decimal('quantity', 14, 4)->default(0);
            $table->string('unit', 10)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('quote_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_item_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->foreignId('consumption_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('material_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('labor_task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('unit', 10)->nullable();
            $table->decimal('quantity_raw', 14, 4)->default(0);
            $table->decimal('waste_pct', 6, 2)->default(0);
            $table->decimal('quantity', 14, 4)->default(0);
            $table->decimal('packs', 14, 4)->nullable();
            $table->decimal('hours', 14, 4)->nullable();
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->date('price_valid_from')->nullable();
            $table->boolean('price_is_stale')->default(false);
            $table->boolean('price_missing')->default(false);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->text('explanation')->nullable();
            $table->boolean('is_override')->default(false);
            $table->string('override_reason')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('quote_assumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('parameter', 60)->nullable();
            $table->string('value')->nullable();
            $table->text('text');
            $table->string('source', 10)->default('rule');
            $table->string('status', 20)->default('suggested');
            $table->decimal('confidence', 4, 3)->nullable();
            $table->boolean('show_in_pdf')->default(true);
            $table->timestamps();
        });

        Schema::create('quote_unrecognized', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->text('text');
            $table->text('reason')->nullable();
            $table->boolean('resolved')->default(false);
            $table->timestamps();
        });

        Schema::create('quote_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->text('text');
            $table->boolean('resolved')->default(false);
            $table->timestamps();
        });

        Schema::create('quote_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->timestamps();
        });

        Schema::create('quote_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['quote_notes', 'quote_status_history', 'quote_questions', 'quote_unrecognized', 'quote_assumptions', 'quote_lines', 'quote_items', 'quotes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
