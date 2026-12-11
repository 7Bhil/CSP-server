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
        Schema::create('inscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')
                ->constrained('eleves')
                ->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')
                ->constrained('annees_scolaires')
                ->restrictOnDelete();
            $table->foreignId('classe_id')
                ->constrained('classes')
                ->restrictOnDelete();
            $table->string('statut', 30)->default('active')->index();
            $table->string('resultat', 50)->nullable();
            $table->text('motif_inactivite')->nullable();
            $table->timestamp('statut_modifie_le')->nullable();
            $table->foreignId('statut_modifie_par')
                ->nullable()
                ->constrained('utilisateurs')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['eleve_id', 'annee_scolaire_id']);
            $table->index(['classe_id', 'statut']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inscriptions');
    }
};
