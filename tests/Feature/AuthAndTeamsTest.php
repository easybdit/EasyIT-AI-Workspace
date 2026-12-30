<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndTeamsTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_user_owns_the_workspace_and_later_users_join_it(): void
    {
        $this->post('/register', ['name' => 'Md', 'email' => 'md@example.test', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123', 'team_name' => 'EasyIT'])
            ->assertRedirect('/chat');
        $first = User::where('email', 'md@example.test')->first();
        $this->assertSame('owner', $first->roleIn());
        $this->assertTrue($first->is_super_admin);
        $this->assertSame('EasyIT', $first->currentTeam->name);

        auth()->logout();
        $this->post('/register', ['name' => 'Arman', 'email' => 'a@example.test', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123']);
        $second = User::where('email', 'a@example.test')->first();
        $this->assertSame($first->current_team_id, $second->current_team_id);
        $this->assertSame('member', $second->roleIn());
    }

    public function test_saas_mode_gives_each_sign_up_its_own_team(): void
    {
        config(['workspace.mode' => 'saas']);
        $this->post('/register', ['name' => 'A', 'email' => 'a@x.test', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123']);
        auth()->logout();
        $this->post('/register', ['name' => 'B', 'email' => 'b@x.test', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123']);
        $this->assertNotSame(User::where('email', 'a@x.test')->value('current_team_id'), User::where('email', 'b@x.test')->value('current_team_id'));
    }

    public function test_registration_can_be_closed_after_the_first_user(): void
    {
        $this->owner();
        config(['workspace.allow_registration' => false]);
        $this->post('/register', ['name' => 'X', 'email' => 'x@x.test', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123'])->assertForbidden();
    }

    public function test_pages_need_sign_in_and_admin_pages_need_admin(): void
    {
        $this->get('/chat')->assertRedirect('/login');
        $owner = $this->owner();
        $member = $this->memberOf($owner->currentTeam);
        $this->actingAs($member)->get('/admin/providers')->assertForbidden();
        $this->actingAs($owner)->get('/admin/providers')->assertOk();
    }

    public function test_the_package_demo_chat_is_switched_off(): void
    {
        $this->get('/ai-chat')->assertNotFound();
        $this->post('/ai-chat/api/stream')->assertNotFound();
        $this->post('/ai-chat/api/commerce/orders/ask')->assertNotFound();
    }

    public function test_login_page_shows_the_brand(): void
    {
        $owner = $this->owner();
        $team = $owner->currentTeam;
        $team->update(['settings' => ['brand' => ['name' => 'PIS AI', 'primary_color' => '#ff0000']]]);
        $this->get('/login')->assertInertia(fn ($page) => $page->component('Auth/Login')->where('brand.name', 'PIS AI'));
    }
}
