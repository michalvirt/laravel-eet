<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('ico', 12)->unique();
            $table->string('legal_form_code', 3)->nullable();
            $table->string('dic')->nullable();
            $table->boolean('is_vat_payer')->default(false);
            $table->date('vat_status_valid_from')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('scope_acknowledged_at')->nullable();
            $table->uuid('scope_acknowledged_by')->nullable();
            $table->string('street');
            $table->string('city');
            $table->string('zip', 5);
            $table->string('registry_note')->nullable();
            $table->string('bank_account')->nullable();
            $table->string('iban')->nullable();
            $table->string('print_width')->default('58mm');
            $table->string('receipt_footer')->nullable();
            $table->json('money_settings')->nullable();
            $table->boolean('eet_enabled')->default(false);
            $table->string('eet_exempt_reason')->nullable();
            $table->string('eet_eic')->nullable();
            $table->string('eet_qr_trigger')->default('payment_confirmed');
            $table->string('ares_source')->default('manual');
            $table->timestamp('ares_fetched_at')->nullable();
            $table->date('ares_record_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('role');
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('eet_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('id_jednotky');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'id_jednotky']);
        });

        Schema::create('eet_certificates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('label');
            $table->longText('certificate_encrypted');
            $table->text('password_encrypted');
            $table->string('serial');
            $table->string('fingerprint_sha256', 64);
            $table->string('subject_eic');
            $table->timestamp('valid_from');
            $table->timestamp('expires_at');
            $table->string('environment');
            $table->string('status')->default('active');
            $table->uuid('replaced_by_id')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('material_purged_at')->nullable();
            $table->foreignUuid('uploaded_by')->constrained('users');
            $table->timestamps();
            $table->unique(['company_id', 'fingerprint_sha256']);
            $table->unique(['company_id', 'serial']);
            $table->index(['company_id', 'expires_at']);
        });

        Schema::create('eet_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('eet_unit_id')->constrained('eet_units');
            $table->string('id_pokl', 20);
            $table->string('name');
            $table->foreignUuid('eet_certificate_id')->nullable()->constrained('eet_certificates');
            $table->string('money_place_code', 10)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['eet_unit_id', 'id_pokl']);
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('document_series', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('eet_device_id')->nullable()->constrained('eet_devices');
            $table->string('kind');
            $table->string('prefix', 12);
            $table->unsignedInteger('next_number')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'prefix']);
            $table->index(['eet_device_id', 'kind', 'is_active']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('document_number');
            $table->foreignUuid('series_id')->constrained('document_series');
            $table->foreignUuid('eet_device_id')->nullable()->constrained('eet_devices');
            $table->string('idempotency_key');
            $table->string('type');
            $table->uuid('storno_of_document_id')->nullable();
            $table->string('payment_method');
            $table->boolean('is_contact_payment');
            $table->string('payment_status');
            $table->timestamp('paid_at')->nullable();
            $table->string('document_kind');
            $table->string('currency', 3)->default('CZK');
            $table->decimal('amount_due', 12, 2);
            $table->string('refund_method')->nullable();
            $table->timestamp('qr_first_presented_at')->nullable();
            $table->uuid('qr_first_presented_by')->nullable();
            $table->string('qr_first_presented_channel')->nullable();
            $table->unsignedInteger('qr_presented_count')->default(0);
            $table->timestamp('qr_last_presented_at')->nullable();
            $table->json('render_data');
            $table->unsignedSmallInteger('render_data_schema');
            $table->string('render_data_sha256', 64);
            $table->string('pdf_template_version');
            $table->string('pdf_first_hash', 64)->nullable();
            $table->boolean('is_late_entry')->default(false);
            $table->json('supplier_snapshot');
            $table->timestamp('issued_at');
            $table->date('duzp')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_ico', 8)->nullable();
            $table->string('customer_dic')->nullable();
            $table->string('customer_address')->nullable();
            $table->string('customer_email')->nullable();
            $table->decimal('total_without_vat', 12, 2);
            $table->decimal('total_vat', 12, 2);
            $table->decimal('total_amount', 12, 2);
            $table->string('variable_symbol')->nullable();
            $table->text('spayd_string')->nullable();
            $table->string('pdf_path')->nullable();
            $table->uuid('money_s3_export_id')->nullable();
            $table->timestamp('exported_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'document_number']);
            $table->unique(['company_id', 'idempotency_key']);
            $table->unique('storno_of_document_id');
            $table->index(['company_id', 'issued_at']);
            $table->index(['company_id', 'exported_at']);
            $table->index(['company_id', 'payment_status']);
            $table->foreign('storno_of_document_id')->references('id')->on('documents');
        });

        Schema::create('document_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents');
            $table->unsignedSmallInteger('position');
            $table->string('name');
            $table->decimal('quantity', 10, 3);
            $table->string('unit');
            $table->boolean('is_discount')->default(false);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('total_without_vat', 12, 2);
            $table->decimal('total_vat', 12, 2);
            $table->decimal('total_with_vat', 12, 2);
        });

        Schema::create('eet_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('document_id')->unique()->constrained('documents');
            $table->string('eic');
            $table->string('id_jednotky');
            $table->string('id_pokl', 20);
            $table->string('porad_cis', 25);
            $table->timestamp('sale_at')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('environment');
            $table->timestamp('deadline_at')->nullable();
            $table->string('status');
            $table->string('trigger');
            $table->timestamp('triggered_at')->nullable();
            $table->uuid('triggered_by_user_id')->nullable();
            $table->string('trigger_channel')->nullable();
            $table->foreignUuid('eet_device_id')->nullable()->constrained('eet_devices');
            $table->uuid('registered_attempt_id')->nullable();
            $table->uuid('registered_certificate_id')->nullable();
            $table->string('registered_cert_serial')->nullable();
            $table->string('registered_cert_fingerprint_sha256', 64)->nullable();
            $table->timestamp('registered_cert_valid_from')->nullable();
            $table->timestamp('registered_cert_valid_to')->nullable();
            $table->timestamp('registered_signed_at')->nullable();
            $table->string('pok_code')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
            $table->index(['status', 'deadline_at']);
            $table->index(['company_id', 'status']);
            $table->foreign('registered_certificate_id')->references('id')->on('eet_certificates');
        });

        Schema::create('eet_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('eet_submission_id')->constrained('eet_submissions');
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('eet_certificate_id')->nullable()->constrained('eet_certificates');
            $table->string('cert_serial')->nullable();
            $table->string('cert_fingerprint_sha256', 64)->nullable();
            $table->timestamp('cert_valid_from')->nullable();
            $table->timestamp('cert_valid_to')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->uuid('message_uuid');
            $table->boolean('first_send');
            $table->timestamp('started_at');
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('outcome');
            $table->string('error_code')->nullable();
            $table->json('warnings')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->index(['eet_submission_id', 'started_at']);
        });

        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->foreign('registered_attempt_id')->references('id')->on('eet_attempts');
        });

        Schema::create('vat_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code');
            $table->decimal('rate', 5, 2);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
        });

        Schema::create('company_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->string('kind');
            $table->string('sha256', 64);
            $table->string('mime');
            $table->string('path');
            $table->timestamp('created_at')->nullable();
            $table->unique(['company_id', 'sha256']);
        });

        Schema::create('pdf_template_versions', function (Blueprint $table) {
            $table->string('version')->primary();
            $table->string('status');
            $table->date('introduced_at');
            $table->string('renderer_package');
            $table->string('fixtures_sha256')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_ref')->nullable();
            $table->text('notes')->nullable();
        });

        Schema::create('money_s3_exports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('export_type');
            $table->unsignedInteger('documents_count');
            $table->string('file_path');
            $table->string('file_sha256', 64);
            $table->unsignedInteger('file_size');
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->string('generator_version');
            $table->timestamp('last_downloaded_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreign('money_s3_export_id')->references('id')->on('money_s3_exports');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->nullable()->constrained('companies');
            $table->foreignUuid('user_id')->nullable()->constrained('users');
            $table->string('event');
            $table->string('auditable_type')->nullable();
            $table->uuid('auditable_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['company_id', 'created_at']);
        });

        $now = now()->toDateTimeString();
        foreach (['21' => '21.00', '12' => '12.00', '0' => '0.00'] as $code => $rate) {
            DB::table('vat_rates')->insert([
                'id' => (string) Str::uuid7(),
                'code' => $code,
                'rate' => $rate,
                'valid_from' => '2024-01-01',
                'valid_to' => null,
            ]);
        }

        DB::table('pdf_template_versions')->insert([
            'version' => 'v1',
            'status' => 'active',
            'introduced_at' => '2026-12-14',
            'renderer_package' => 'dompdf/dompdf:3',
            'notes' => 'První šablona účtenky 58/80 mm.',
            'verified_at' => $now,
        ]);

        $this->amountChecks();
    }

    private function amountChecks(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER documents_amount_insert
                BEFORE INSERT ON documents
                FOR EACH ROW
                WHEN NEW.amount_due != NEW.total_amount OR NEW.amount_due != ROUND(NEW.amount_due, 0)
                BEGIN
                    SELECT RAISE(ABORT, 'amount check failed');
                END;
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER documents_amount_update
                BEFORE UPDATE ON documents
                FOR EACH ROW
                WHEN NEW.amount_due != NEW.total_amount OR NEW.amount_due != ROUND(NEW.amount_due, 0)
                BEGIN
                    SELECT RAISE(ABORT, 'amount check failed');
                END;
            SQL);

            return;
        }

        DB::statement('ALTER TABLE documents ADD CONSTRAINT documents_amount_due_matches CHECK (amount_due = total_amount)');
        DB::statement('ALTER TABLE documents ADD CONSTRAINT documents_amount_due_whole CHECK (amount_due = ROUND(amount_due, 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['money_s3_export_id']);
        });
        Schema::dropIfExists('money_s3_exports');
        Schema::dropIfExists('pdf_template_versions');
        Schema::dropIfExists('company_assets');
        Schema::dropIfExists('vat_rates');
        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->dropForeign(['registered_attempt_id']);
        });
        Schema::dropIfExists('eet_attempts');
        Schema::dropIfExists('eet_submissions');
        Schema::dropIfExists('document_items');
        DB::unprepared('DROP TRIGGER IF EXISTS documents_amount_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS documents_amount_update');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_series');
        Schema::dropIfExists('eet_devices');
        Schema::dropIfExists('eet_certificates');
        Schema::dropIfExists('eet_units');
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('companies');
    }
};
