<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absences_retards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained('eleves')->cascadeOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->date('date_evenement')->index();
            $table->string('type', 20);
            $table->string('motif', 500)->nullable();
            $table->string('statut', 20)->default('pending')->index();
            $table->foreignId('enregistre_par')->constrained('utilisateurs');
            $table->foreignId('valide_par')->nullable()->constrained('utilisateurs');
            $table->timestamp('valide_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absences_retards');
    }
};
