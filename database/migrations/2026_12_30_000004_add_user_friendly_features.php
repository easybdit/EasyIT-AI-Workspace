<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Files dropped into a chat live in a hidden knowledge base that belongs to that chat.
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->foreignId('conversation_id')->nullable()->after('provider_id')->constrained()->cascadeOnDelete();
        });

        // Invite links: anyone with the link can join this team with the given role.
        Schema::create('team_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token', 64)->unique();
            $table->string('role')->default('member');
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // Questions an assistant suggests on an empty chat.
        Schema::table('assistants', function (Blueprint $table) {
            $table->json('starters')->nullable()->after('tools');
            $table->string('icon')->nullable()->after('starters');
        });
    }

    public function down(): void
    {
        Schema::table('assistants', fn (Blueprint $t) => $t->dropColumn(['starters', 'icon']));
        Schema::dropIfExists('team_invites');
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conversation_id');
        });
    }
};
