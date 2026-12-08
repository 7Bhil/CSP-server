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
        Schema::create('profils_etablissement', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('slogan')->nullable();
            $table->json('presentation')->nullable();
            $table->json('points_forts')->nullable();
            $table->json('chiffres_cles')->nullable();
            $table->json('coordonnees')->nullable();
            $table->string('chemin_logo', 500)->nullable();
            $table->string('chemin_image_banniere', 500)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profils_etablissement');
    }
};
