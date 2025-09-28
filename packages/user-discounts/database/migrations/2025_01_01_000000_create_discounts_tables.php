<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->enum('type', ['percentage', 'fixed']);
            $table->decimal('value', 10, 2);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('per_user_usage_limit')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('user_discounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('discount_id');
            $table->unsignedInteger('usage_count')->default(0);
            $table->boolean('revoked')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'discount_id']);
            $table->index(['user_id']);
            $table->foreign('discount_id')->references('id')->on('discounts')->cascadeOnDelete();
        });

        Schema::create('discount_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('discount_id');
            $table->string('action'); // assigned, revoked, applied
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('amount_before', 12, 2)->nullable();
            $table->decimal('amount_after', 12, 2)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id']);
            $table->index(['discount_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_audits');
        Schema::dropIfExists('user_discounts');
        Schema::dropIfExists('discounts');
    }
};




