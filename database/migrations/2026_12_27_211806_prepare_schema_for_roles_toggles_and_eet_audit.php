<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('default_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('temporary_password_expires_at')->nullable();
        });

        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->timestamp('first_attempt_at')->nullable();
        });

        Schema::create('feature_toggles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('key');
            $table->boolean('enabled');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'key']);
        });

        Schema::create('eet_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignUuid('eet_submission_id')->nullable()->constrained('eet_submissions');
            $table->foreignUuid('document_id')->nullable()->constrained('documents');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source');
            // Device and certificate ids are kept without foreign keys so the record outlives them.
            $table->uuid('eet_device_id')->nullable();
            $table->string('id_pokl', 20);
            $table->uuid('eet_certificate_id')->nullable();
            $table->string('certificate_serial')->nullable();
            $table->uuid('message_uuid');
            $table->unsignedSmallInteger('attempt_number');
            $table->boolean('verification')->default(false);
            $table->boolean('first_send');
            $table->string('endpoint');
            $table->timestamp('requested_at');
            $table->timestamp('responded_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->longText('request_xml');
            $table->longText('response_xml')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('global_transaction_id', 64)->nullable();
            $table->string('result');
            $table->boolean('signature_verified')->nullable();
            $table->boolean('test_flag')->default(false);
            $table->string('pok', 39)->nullable();
            $table->string('error_code', 40)->nullable();
            $table->text('error_message')->nullable();
            $table->json('warnings')->nullable();
            $table->index(['company_id', 'requested_at']);
            $table->index(['eet_submission_id', 'requested_at']);
            $table->index(['company_id', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eet_transactions');
        Schema::dropIfExists('feature_toggles');

        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->dropColumn('first_attempt_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_company_id');
            $table->dropColumn(['must_change_password', 'temporary_password_expires_at']);
        });
    }
};
