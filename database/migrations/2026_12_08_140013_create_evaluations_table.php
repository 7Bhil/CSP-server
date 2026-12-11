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
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classe_id')
                ->constrained('classes')
                ->restrictOnDelete();
            $table->foreignId('matiere_id')
                ->constrained('matieres')
                ->restrictOnDelete();
            $table->foreignId('periode_id')
                ->constrained('periodes')
                ->restrictOnDelete();
            $table->foreignId('enseignant_id')
                ->constrained('utilisateurs')
                ->restrictOnDelete();
            $table->string('type', 50);
            $table->string('titre');
            $table->date('date_evaluation');
            $table->string('statut', 30)->default('brouillon');
            $table->timestamp('soumis_le')->nullable();
            $table->timestamp('confirme_le')->nullable();
            $table->foreignId('confirme_par')
                ->nullable()
                ->constrained('utilisateurs')
                ->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['classe_id', 'statut']);
            $table->index(['periode_id', 'matiere_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evaluations');
    }
};
