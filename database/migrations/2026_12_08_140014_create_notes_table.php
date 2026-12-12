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
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')
                ->constrained('evaluations')
                ->restrictOnDelete();
            $table->foreignId('inscription_id')
                ->constrained('inscriptions')
                ->restrictOnDelete();
            $table->decimal('valeur', 4, 2)->nullable();
            $table->boolean('est_absent')->default(false);
            $table->text('commentaire')->nullable();
            $table->boolean('necessite_verification')->default(false);
            $table->timestamps();

            $table->unique(['evaluation_id', 'inscription_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
