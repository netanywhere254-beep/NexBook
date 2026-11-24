<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nexbook_payments', function (Blueprint $table): void {
            $table->uuid('idempotency_key')->nullable()->after('reference');
            $table->char('request_hash', 64)->nullable()->after('idempotency_key');
            $table->unique(['organization_id', 'idempotency_key'], 'nexbook_payments_org_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('nexbook_payments', function (Blueprint $table): void {
            $table->dropUnique('nexbook_payments_org_idempotency_unique');
            $table->dropColumn(['idempotency_key', 'request_hash']);
        });
    }
};
