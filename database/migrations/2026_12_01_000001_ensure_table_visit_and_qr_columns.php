<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('tables')) {
            if (!Schema::hasColumn('tables', 'qr_token')) {
                Schema::table('tables', function (Blueprint $table) {
                    $table->string('qr_token', 64)->nullable()->after('status');
                });
            }
            if (!Schema::hasColumn('tables', 'visit_token')) {
                Schema::table('tables', function (Blueprint $table) {
                    $table->string('visit_token', 64)->nullable();
                });
            }
            if (!Schema::hasColumn('tables', 'visit_started_at')) {
                Schema::table('tables', function (Blueprint $table) {
                    $table->timestamp('visit_started_at')->nullable();
                });
            }
        }

        if (Schema::hasTable('notifications') && !Schema::hasColumn('notifications', 'read_by_users')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->json('read_by_users')->nullable();
            });
        }

        if (!Schema::hasTable('inventory_movements')) {
            Schema::create('inventory_movements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->index();
                $table->integer('delta');
                $table->string('reason', 50);
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->unsignedBigInteger('order_detail_id')->nullable()->index();
                $table->unsignedBigInteger('import_receipt_id')->nullable()->index();
                $table->string('idempotency_key', 128)->unique();
                $table->unsignedBigInteger('actor_id')->nullable()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('payment_intents')) {
            Schema::create('payment_intents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('gateway', 32);
                $table->string('merchant_id', 64)->nullable();
                $table->string('request_id', 128)->index();
                $table->decimal('expected_amount', 15, 2);
                $table->string('currency', 10)->default('VND');
                $table->string('status', 32)->default('pending');
                $table->string('gateway_transaction_id', 128)->nullable()->unique();
                $table->timestamp('expires_at')->nullable();
                $table->json('payload')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Idempotent safety migration: giữ nguyên dữ liệu và cột khi rollback
    }
};
