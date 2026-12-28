<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->copyAttempts();

        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->dropForeign(['registered_attempt_id']);
        });
        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->renameColumn('registered_attempt_id', 'registered_transaction_id');
        });
        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->foreign('registered_transaction_id')->references('id')->on('eet_transactions');
        });

        Schema::dropIfExists('eet_attempts');
    }

    public function down(): void
    {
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
            $table->dropForeign(['registered_transaction_id']);
        });
        DB::table('eet_submissions')->update(['registered_transaction_id' => null]);
        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->renameColumn('registered_transaction_id', 'registered_attempt_id');
        });
        Schema::table('eet_submissions', function (Blueprint $table) {
            $table->foreign('registered_attempt_id')->references('id')->on('eet_attempts');
        });
    }

    /**
     * Older attempts never stored the messages, so their XML stays empty.
     */
    private function copyAttempts(): void
    {
        $numbers = [];
        $attempts = DB::table('eet_attempts')->orderBy('started_at')->orderBy('id')->get();

        foreach ($attempts as $attempt) {
            $submission = DB::table('eet_submissions')->where('id', $attempt->eet_submission_id)->first();
            $numbers[$submission->id] = ($numbers[$submission->id] ?? 0) + 1;

            DB::table('eet_transactions')->insert([
                'id' => $attempt->id,
                'company_id' => $attempt->company_id,
                'eet_submission_id' => $submission->id,
                'document_id' => $submission->document_id,
                'source' => 'migrated',
                'eet_device_id' => $submission->eet_device_id,
                'id_pokl' => $submission->id_pokl,
                'eet_certificate_id' => $attempt->eet_certificate_id,
                'certificate_serial' => $attempt->cert_serial,
                'message_uuid' => $attempt->message_uuid,
                'attempt_number' => $numbers[$submission->id],
                'first_send' => $attempt->first_send,
                'endpoint' => (string) config('eet.endpoint'),
                'requested_at' => $attempt->started_at,
                'duration_ms' => $attempt->duration_ms,
                'request_xml' => '',
                'http_status' => $attempt->http_status,
                'result' => $attempt->outcome,
                'error_code' => $attempt->error_code,
            ]);
        }
    }
};
