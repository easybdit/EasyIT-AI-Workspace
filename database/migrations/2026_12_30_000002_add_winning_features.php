<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('command', 40);
            $table->string('title');
            $table->text('content');
            $table->string('visibility')->default('team');
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('models')->nullable();
            $table->timestamps();
        });

        Schema::create('group_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['group_id', 'user_id']);
        });

        Schema::table('assistants', function (Blueprint $table) {
            $table->json('group_ids')->nullable()->after('visibility');
            $table->string('widget_token', 64)->nullable()->unique()->after('group_ids');
            $table->json('widget_origins')->nullable()->after('widget_token');
            $table->string('widget_greeting')->nullable()->after('widget_origins');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->tinyInteger('feedback')->nullable()->after('tool_calls');
            $table->string('feedback_note', 500)->nullable()->after('feedback');
            $table->json('attachments')->nullable()->after('feedback_note');
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $t) => $t->dropColumn(['feedback', 'feedback_note', 'attachments']));
        Schema::table('assistants', function (Blueprint $t) {
            $t->dropUnique(['widget_token']);
            $t->dropColumn(['group_ids', 'widget_token', 'widget_origins', 'widget_greeting']);
        });
        Schema::dropIfExists('group_user');
        Schema::dropIfExists('groups');
        Schema::dropIfExists('prompts');
    }
};
