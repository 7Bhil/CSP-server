<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notifications_utilisateurs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')
                ->constrained('utilisateurs')
                ->cascadeOnDelete();
            $table->string('type', 100);
            $table->string('titre');
            $table->text('contenu');
            $table->json('donnees')->nullable();
            $table->timestamp('lu_le')->nullable();
            $table->string('cle_deduplication')->nullable()->unique();
            $table->timestamps();

            $table->index(['utilisateur_id', 'lu_le']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications_utilisateurs');
    }
};
