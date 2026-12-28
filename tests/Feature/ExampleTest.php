<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /** Le dashboard est protégé : un visiteur non connecté est renvoyé vers la page de connexion */
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_login_page_is_available(): void
    {
        $this->get('/login')->assertOk();
    }

    /** Les pages internes ne sont jamais servies sans connexion */
    public function test_internal_pages_require_authentication(): void
    {
        foreach (['/cohorte-b/selection', '/accumulation-mii', '/suivi-a/graphiques', '/suivi-b/graphiques'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }
}
