<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NexbookAuthenticationPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_homepage_redirects_to_sign_in(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_guest_can_open_sign_in_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Welcome back')
            ->assertSee('Sign in')
            ->assertSee('/register');
    }

    public function test_guest_can_open_registration_page(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('Create your NexBook account')
            ->assertSee('password_confirmation')
            ->assertSee('/login');
    }
}
