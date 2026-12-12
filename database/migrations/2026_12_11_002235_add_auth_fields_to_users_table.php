<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Étape 1 : ajout de login nullable pour compatibilité avec une table users déjà remplie
        Schema::table('users', function (Blueprint $table) {
            $table->string('login')->nullable()->after('name');
            $table->string('email')->nullable()->change();
            $table->boolean('must_change_password')->default(false)->after('password');
            $table->boolean('is_suspended')->default(false)->after('must_change_password');
        });

        // Étape 2 : backfill d'un login unique pour les utilisateurs existants
        $usedLogins = [];
        DB::table('users')
            ->select(['id', 'email'])
            ->orderBy('id')
            ->chunkById(100, function ($users) use (&$usedLogins): void {
                foreach ($users as $user) {
                    $candidate = is_string($user->email) && trim($user->email) !== ''
                        ? mb_strtolower(trim($user->email))
                        : 'user-'.$user->id;

                    if (isset($usedLogins[$candidate])) {
                        $candidate = 'user-'.$user->id;
                    }

                    $usedLogins[$candidate] = true;

                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['login' => $candidate]);
                }
            });

        // Étape 3 : application des contraintes NOT NULL et UNIQUE
        Schema::table('users', function (Blueprint $table) {
            $table->string('login')->nullable(false)->unique()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login']);
            $table->dropColumn(['login', 'must_change_password', 'is_suspended']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
