<?php

use App\Database\SensitiveDatabase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Phase 2, step 2a: the CRM records (docs/phase-2-plan.md, approved 4 Dec 2026).
|
|  - clients gains website, status, source and LinkedIn.
|  - client_co_owners: besides the single owner (clients.owner_person_id), any
|    number of co-owners. Owners and co-owners can always see the client.
|  - contacts and deals belong to a client and are visible to whoever can see it.
|  - deal_stages: the pipeline (Lead → Contacted → Meeting → Proposal sent →
|    Negotiation → Won / Lost).
|  - deal_financials (value, probability, expected margin) live in the
|    sensitive database: employees see them, freelancers never do.
*/
return new class extends Migration
{
    /** @var list<array{string, bool, bool}> name, is_won, is_lost */
    private const STAGES = [
        ['Lead', false, false],
        ['Contacted', false, false],
        ['Meeting', false, false],
        ['Proposal sent', false, false],
        ['Negotiation', false, false],
        ['Won', true, false],
        ['Lost', false, true],
    ];

    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('status', 20)->default('prospect')->after('sector'); // prospect | client | former
            $table->string('website')->nullable()->after('status');
            $table->string('linkedin_url')->nullable()->after('website');
            $table->string('source', 40)->nullable()->after('linkedin_url');      // how we met them
        });

        Schema::create('client_co_owners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['client_id', 'person_id']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('full_name');
            $table->string('job_title')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone', 40)->nullable();
            $table->string('linkedin_url')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('owner_person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('source', 20)->default('manual');   // manual | import | gmail
            $table->boolean('opted_out')->default(false);       // asked not to be contacted
            $table->string('classification', 20)->default('restricted');
            $table->foreignId('created_by')->nullable()->constrained('people')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'full_name']);
        });

        Schema::create('deal_stages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->unsignedSmallInteger('position');
            $table->boolean('is_won')->default(false);
            $table->boolean('is_lost')->default(false);
            $table->timestamps();
        });

        $now = now();
        foreach (self::STAGES as $i => [$name, $won, $lost]) {
            DB::table('deal_stages')->insert([
                'name' => $name, 'position' => ($i + 1) * 10, 'is_won' => $won, 'is_lost' => $lost,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->foreignId('deal_stage_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete(); // the event, once it exists
            $table->date('expected_on')->nullable();
            $table->string('next_step')->nullable();
            $table->date('next_step_on')->nullable()->index();
            $table->string('classification', 20)->default('restricted');
            $table->foreignId('created_by')->nullable()->constrained('people')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'deal_stage_id']);
        });

        // Sensitive: in its own database on staging and production, so no
        // foreign keys can point across to the main one.
        $separate = SensitiveDatabase::isSeparate();
        Schema::connection(SensitiveDatabase::migrationConnection())->create('deal_financials', function (Blueprint $table) use ($separate) {
            $table->id();
            $separate
                ? $table->unsignedBigInteger('deal_id')->unique()
                : $table->foreignId('deal_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('value')->nullable();            // encrypted at field level
            $table->char('currency', 3)->default('EUR');
            $table->unsignedTinyInteger('probability')->nullable(); // percent
            $table->text('expected_margin')->nullable();  // encrypted; percent of the value
            $table->string('classification', 20)->default('restricted');
            $separate
                ? $table->unsignedBigInteger('created_by')->nullable()
                : $table->foreignId('created_by')->nullable()->constrained('people')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(SensitiveDatabase::migrationConnection())->dropIfExists('deal_financials');
        Schema::dropIfExists('deals');
        Schema::dropIfExists('deal_stages');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('client_co_owners');

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['status', 'website', 'linkedin_url', 'source']);
        });
    }
};
