<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nexbook_invoice_lines', function (Blueprint $table): void {
            $table->decimal('gross_total', 18, 2)->default(0)->after('line_total');
            $table->string('tax_code', 40)->nullable()->after('gross_total');
            $table->foreignId('tax_rule_id')->nullable()->after('tax_code')
                ->constrained('nexbook_tax_rules')->restrictOnDelete();
            $table->unsignedInteger('tax_rule_version')->nullable()->after('tax_rule_id');
            $table->unsignedInteger('tax_rate_basis_points')->nullable()->after('tax_rule_version');
            $table->decimal('tax_amount', 18, 2)->default(0)->after('tax_rate_basis_points');
            $table->boolean('tax_inclusive')->default(false)->after('tax_amount');
            $table->string('tax_legal_reference', 255)->nullable()->after('tax_inclusive');
            $table->text('tax_source_url')->nullable()->after('tax_legal_reference');
        });
        DB::table('nexbook_invoice_lines')->where('gross_total', 0)->update(['gross_total' => DB::raw('line_total')]);
    }

    public function down(): void
    {
        Schema::table('nexbook_invoice_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tax_rule_id');
            $table->dropColumn([
                'gross_total', 'tax_code', 'tax_rule_version', 'tax_rate_basis_points',
                'tax_amount', 'tax_inclusive', 'tax_legal_reference', 'tax_source_url',
            ]);
        });
    }
};
