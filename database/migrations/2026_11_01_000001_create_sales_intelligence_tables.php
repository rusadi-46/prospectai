<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'workspace_key')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->string('workspace_key')->default('internal')->index();
            });
        }

        if (! Schema::hasTable('service_catalog')) {
            Schema::create('service_catalog', function (Blueprint $table) {
                $table->id();
                $table->string('workspace_key')->default('internal')->index();
                $table->string('code', 80);
                $table->string('name');
                $table->string('category')->nullable()->index();
                $table->text('description')->nullable();
                $table->string('billing_type')->default('fixed');
                $table->decimal('default_price', 14, 2)->default(0);
                $table->string('currency', 3)->default('IDR');
                $table->boolean('is_active')->default(true)->index();
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->unique(['workspace_key', 'code']);
            });
        }

        if (! Schema::hasTable('sales_deals')) {
            Schema::create('sales_deals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->string('workspace_key')->default('internal')->index();
                $table->string('title');
                $table->string('stage')->default('qualified')->index();
                $table->decimal('deal_value', 14, 2)->default(0);
                $table->string('currency', 3)->default('IDR');
                $table->unsignedTinyInteger('probability')->default(10);
                $table->date('expected_close_date')->nullable()->index();
                $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('lost_reason')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->index(['workspace_key', 'stage']);
                $table->unique(['lead_id', 'workspace_key']);
            });
        }

        if (! Schema::hasTable('sales_tasks')) {
            Schema::create('sales_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->foreignId('deal_id')->nullable()->constrained('sales_deals')->nullOnDelete();
                $table->string('workspace_key')->default('internal')->index();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->string('type')->default('follow_up');
                $table->string('title');
                $table->text('description')->nullable();
                $table->timestamp('due_at')->nullable()->index();
                $table->timestamp('completed_at')->nullable();
                $table->string('status')->default('open')->index();
                $table->timestamps();
                $table->index(['workspace_key', 'status', 'due_at']);
            });
        }

        if (Schema::hasTable('proposals')) {
            Schema::table('proposals', function (Blueprint $table) {
                if (! Schema::hasColumn('proposals', 'workspace_key')) {
                    $table->string('workspace_key')->default('internal')->index();
                }
                if (! Schema::hasColumn('proposals', 'subtotal')) {
                    $table->decimal('subtotal', 14, 2)->default(0);
                }
                if (! Schema::hasColumn('proposals', 'discount_amount')) {
                    $table->decimal('discount_amount', 14, 2)->default(0);
                }
                if (! Schema::hasColumn('proposals', 'tax_rate')) {
                    $table->decimal('tax_rate', 6, 3)->default(0);
                }
                if (! Schema::hasColumn('proposals', 'tax_amount')) {
                    $table->decimal('tax_amount', 14, 2)->default(0);
                }
                if (! Schema::hasColumn('proposals', 'valid_until')) {
                    $table->date('valid_until')->nullable();
                }
                if (! Schema::hasColumn('proposals', 'sent_at')) {
                    $table->timestamp('sent_at')->nullable();
                }
                if (! Schema::hasColumn('proposals', 'accepted_at')) {
                    $table->timestamp('accepted_at')->nullable();
                }
                if (! Schema::hasColumn('proposals', 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable();
                }
                if (! Schema::hasColumn('proposals', 'notes')) {
                    $table->text('notes')->nullable();
                }
                if (! Schema::hasColumn('proposals', 'scope_of_work')) {
                    $table->longText('scope_of_work')->nullable();
                }
                if (! Schema::hasColumn('proposals', 'timeline')) {
                    $table->string('timeline')->nullable();
                }
            });
        }

        if (Schema::hasTable('proposal_items') && ! Schema::hasColumn('proposal_items', 'service_catalog_id')) {
            Schema::table('proposal_items', function (Blueprint $table) {
                $table->foreignId('service_catalog_id')->nullable()->constrained('service_catalog')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('proposal_items') && Schema::hasColumn('proposal_items', 'service_catalog_id')) {
            Schema::table('proposal_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('service_catalog_id');
            });
        }

        if (Schema::hasTable('proposals')) {
            Schema::table('proposals', function (Blueprint $table) {
                foreach (['workspace_key', 'subtotal', 'discount_amount', 'tax_rate', 'tax_amount', 'valid_until', 'sent_at', 'accepted_at', 'rejected_at', 'notes', 'scope_of_work', 'timeline'] as $column) {
                    if (Schema::hasColumn('proposals', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('sales_tasks');
        Schema::dropIfExists('sales_deals');
        Schema::dropIfExists('service_catalog');
    }
};
