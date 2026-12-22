<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register()
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_password_length_and_confirmation_without_composition_rules(): void
    {
        $this->get(route('register'))->assertInertia(fn ($page) => $page
            ->where('passwordRules', fn ($rules) => trim($rules, '; ') === 'minlength: 8'));

        $data = ['name' => 'Candidate', 'email' => 'candidate@example.test'];
        foreach ([['abcdefg', 'abcdefg'], ['abcdefgh', 'abcdefgi']] as [$password, $confirmation]) {
            $this->post(route('register.store'), $data + [
                'password' => $password, 'password_confirmation' => $confirmation,
            ])->assertSessionHasErrors('password');
            $this->assertGuest();
        }
        $letters = 'qvhzjkrw';
        $this->post(route('register.store'), $data + [
            'password' => $letters, 'password_confirmation' => $letters,
        ])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }
}
