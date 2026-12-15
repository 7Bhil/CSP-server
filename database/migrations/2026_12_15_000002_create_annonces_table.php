<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annonces', function (Blueprint $table) {
            $table->id();
            $table->string('titre', 200);
            $table->string('resume', 500);
            $table->text('contenu');
            $table->string('audience', 20)->default('all')->index();
            $table->foreignId('auteur_id')->constrained('utilisateurs');
            $table->timestamp('publie_le')->useCurrent()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annonces');
    }
};
