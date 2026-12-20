<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resume_documents', function (Blueprint $table) {
            $table->foreignId('resume_id')->primary()->constrained()->cascadeOnDelete();
            $table->longText('payload');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resume_documents');
    }
};
