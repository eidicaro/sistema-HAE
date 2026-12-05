<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relatorio_arquivos', function (Blueprint $table) {
            $table->softDeletes();
            $table->string('nome_original')->nullable();
        });

        Schema::create('relatorio_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('relatorio_id')->constrained('relatorios')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('acao', 32);
            $table->string('estado_anterior');
            $table->string('estado_novo');
            $table->text('orientacao')->nullable();
            $table->timestamps();
        });

        Schema::table('semestres', fn (Blueprint $table) => $table->string('edital_referencia')->nullable());
        Schema::table('haes', fn (Blueprint $table) => $table->string('edital_referencia')->nullable());
    }

    public function down(): void
    {
        throw new RuntimeException('Migration com histórico institucional. Reverta o código mantendo o esquema aditivo.');
    }
};
