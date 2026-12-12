<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relatorio_eventos', function (Blueprint $table) {
            $table->text('parecer')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Migration com pareceres institucionais. Reverta o código mantendo o esquema aditivo.');
    }
};
