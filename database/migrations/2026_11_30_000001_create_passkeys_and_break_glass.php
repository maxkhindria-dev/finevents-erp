<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Step 4b (CLAUDE.md §5.1):
|  - passkeys: hardware keys / passkeys, required for the Owner and Super Admins.
|    Only the public half of each key is stored; it is not a secret.
|  - break-glass: one sealed emergency account, separate from the Owner's
|    Google account. It doesn't count as a second Owner, and only one can exist.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('credential_id', 512)->unique();   // base64url, from the authenticator
            $table->text('public_key');                       // base64 COSE key (public, not secret)
            $table->string('user_handle', 128);
            $table->unsignedBigInteger('counter')->default(0);
            $table->text('transports')->nullable();           // JSON list (usb, nfc, internal, hybrid)
            $table->string('aaguid', 36)->nullable();         // authenticator model
            $table->boolean('backup_eligible')->nullable();   // synced passkey vs. device-bound key
            $table->timestamp('last_used_at')->nullable();
            $table->string('classification', 20)->default('confidential');
            $table->foreignId('created_by')->nullable()->constrained('people')->nullOnDelete();
            $table->timestamps();
        });

        // The single-Owner rule now ignores the break-glass account, which gets its own single slot.
        Schema::table('people', function (Blueprint $table) {
            $table->dropUnique(['owner_slot']);
        });
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn('owner_slot');
        });
        Schema::table('people', function (Blueprint $table) {
            $table->boolean('is_break_glass')->default(false);
        });
        Schema::table('people', function (Blueprint $table) {
            $table->boolean('owner_slot')->nullable()
                ->virtualAs("case when role = 'owner' and is_break_glass = 0 then 1 else null end");
            $table->boolean('break_glass_slot')->nullable()
                ->virtualAs('case when is_break_glass = 1 then 1 else null end');
        });
        Schema::table('people', function (Blueprint $table) {
            $table->unique('owner_slot');
            $table->unique('break_glass_slot');
        });

        Schema::create('break_glass_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people')->cascadeOnDelete();
            $table->text('passphrase_hash');                  // one-way hash; the passphrase itself is sealed offline
            $table->timestamp('rotated_at');
            $table->timestamp('last_used_at')->nullable();
            $table->string('classification', 20)->default('restricted');
            $table->foreignId('created_by')->nullable()->constrained('people')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('break_glass_credentials');
        Schema::table('people', function (Blueprint $table) {
            $table->dropUnique(['owner_slot']);
            $table->dropUnique(['break_glass_slot']);
        });
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['owner_slot', 'break_glass_slot', 'is_break_glass']);
        });
        Schema::table('people', function (Blueprint $table) {
            $table->boolean('owner_slot')->nullable()->virtualAs("case when role = 'owner' then 1 else null end");
        });
        Schema::table('people', function (Blueprint $table) {
            $table->unique('owner_slot');
        });
        Schema::dropIfExists('passkeys');
    }
};
