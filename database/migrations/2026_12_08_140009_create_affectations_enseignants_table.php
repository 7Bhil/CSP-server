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
        Schema::create('affectations_enseignants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enseignant_id')
                ->constrained('utilisateurs')
                ->restrictOnDelete();
            $table->foreignId('classe_id')
                ->constrained('classes')
                ->restrictOnDelete();
            $table->foreignId('matiere_id')
                ->constrained('matieres')
                ->restrictOnDelete();
            $table->timestamps();

            $table->unique(
                ['enseignant_id', 'classe_id', 'matiere_id'],
                'affectations_enseignants_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('affectations_enseignants');
    }
};
