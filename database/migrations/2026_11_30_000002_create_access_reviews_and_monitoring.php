<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Step 6 (CLAUDE.md §2 and §5.5):
|  - access_reviews: the quarterly sign-off, with a frozen snapshot of who had
|    which access at that moment (evidence for client security reviews).
|  - audit_checks: result of each nightly audit-log integrity check, shown in
|    the audit log viewer.
|  - person_countries: countries each person has signed in from, so a sign-in
|    from a new country can be alerted.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique();            // e.g. 2026-Q4, one sign-off per quarter
            $table->foreignId('reviewed_by')->constrained('people')->restrictOnDelete();
            $table->timestamp('signed_at');
            $table->text('notes')->nullable();
            $table->longText('snapshot');                     // JSON: every account, role, access, last sign-in
            $table->string('classification', 20)->default('confidential');
            $table->foreignId('created_by')->nullable()->constrained('people')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('audit_checks', function (Blueprint $table) {
            $table->id();
            $table->timestamp('ran_at');
            $table->boolean('intact');
            $table->unsignedBigInteger('entries_checked');
            $table->text('problem')->nullable();
        });

        Schema::create('person_countries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->char('country', 2);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->unique(['person_id', 'country']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_countries');
        Schema::dropIfExists('audit_checks');
        Schema::dropIfExists('access_reviews');
    }
};
