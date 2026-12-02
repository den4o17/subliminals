<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();   // секрет в ссылке на результат
            $table->string('email')->index();
            $table->string('mode', 20);               // goal | affirmations
            $table->string('goal', 300)->nullable();
            $table->json('affirmations')->nullable(); // для режима goal заполняется после ответа модели
            $table->string('background', 30);
            $table->string('status', 20)->default('queued')->index(); // queued | processing | done | failed
            $table->string('file')->nullable();
            $table->unsignedInteger('duration')->nullable();
            $table->string('error', 500)->nullable(); // текст для пользователя
            $table->string('ip', 45)->nullable()->index();
            $table->timestamp('paywall_clicked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('source', 30);             // откуда почта: paywall
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('consent_at');
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->unique(['email', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
        Schema::dropIfExists('generations');
    }
};
