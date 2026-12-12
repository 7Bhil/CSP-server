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
        Schema::create('periodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')
                ->constrained('annees_scolaires')
                ->restrictOnDelete();
            $table->string('nom', 100);
            $table->unsignedInteger('ordre');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut', 30)->default('planifiee')->index();
            $table->timestamps();

            $table->unique(['annee_scolaire_id', 'nom']);
            $table->unique(['annee_scolaire_id', 'ordre']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('periodes');
    }
};
