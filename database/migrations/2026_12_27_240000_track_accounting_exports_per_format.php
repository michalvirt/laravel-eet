<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A document could be exported only once. It can now go to each accounting
 * program once, tracked per format.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('money_s3_exports', 'accounting_exports');
        Schema::table('accounting_exports', function (Blueprint $table) {
            $table->string('format')->default('money_s3');
        });

        Schema::create('accounting_export_documents', function (Blueprint $table) {
            $table->foreignUuid('accounting_export_id')->constrained('accounting_exports')->cascadeOnDelete();
            $table->foreignUuid('document_id')->constrained('documents');
            $table->string('format');
            $table->primary(['accounting_export_id', 'document_id']);
            $table->unique(['document_id', 'format']);
        });

        DB::table('documents')->whereNotNull('money_s3_export_id')->orderBy('id')->each(function (object $document): void {
            DB::table('accounting_export_documents')->insert([
                'accounting_export_id' => $document->money_s3_export_id,
                'document_id' => $document->id,
                'format' => 'money_s3',
            ]);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'exported_at']);
            $table->dropForeign(['money_s3_export_id']);
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['money_s3_export_id', 'exported_at']);
        });
        $this->restoreSqliteAmountChecks();
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->uuid('money_s3_export_id')->nullable();
            $table->timestamp('exported_at')->nullable();
            $table->index(['company_id', 'exported_at']);
        });

        DB::table('accounting_export_documents')->where('format', 'money_s3')->orderBy('document_id')->each(function (object $row): void {
            DB::table('documents')->where('id', $row->document_id)->update([
                'money_s3_export_id' => $row->accounting_export_id,
                'exported_at' => DB::table('accounting_exports')->where('id', $row->accounting_export_id)->value('created_at'),
            ]);
        });

        Schema::dropIfExists('accounting_export_documents');
        Schema::table('accounting_exports', function (Blueprint $table) {
            $table->dropColumn('format');
        });
        Schema::rename('accounting_exports', 'money_s3_exports');
        Schema::table('documents', function (Blueprint $table) {
            $table->foreign('money_s3_export_id')->references('id')->on('money_s3_exports');
        });
        $this->restoreSqliteAmountChecks();
    }

    /**
     * SQLite alters a table by rebuilding it, which drops its triggers. The
     * MariaDB CHECK constraints are unaffected.
     */
    private function restoreSqliteAmountChecks(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        foreach (['insert' => 'INSERT', 'update' => 'UPDATE'] as $name => $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS documents_amount_{$name}");
            DB::unprepared(<<<SQL
                CREATE TRIGGER documents_amount_{$name}
                BEFORE {$event} ON documents
                FOR EACH ROW
                WHEN NEW.amount_due != NEW.total_amount OR NEW.amount_due != ROUND(NEW.amount_due, 0)
                BEGIN
                    SELECT RAISE(ABORT, 'amount check failed');
                END;
            SQL);
        }
    }
};
