<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NodeApiClient;
use Tests\TestCase;

class ProfileTypeDisplayTest extends TestCase
{
    public function test_profile_shows_selected_profile_type_instead_of_requester_access_role()
    {
        $user = new User();
        $user->id = 12;
        $user->name = 'Utilizador de teste';
        $user->email = 'user@example.test';
        $user->user_type_id = 4;
        $user->tipo_user = 2;
        $user->phone = '912345678';
        $this->actingAs($user);

        $client = \Mockery::mock(NodeApiClient::class);
        $client->shouldReceive('getAsUser')->with('reservas/historico', [], 2)->once()->andReturn(['data' => []]);
        $this->app->instance(NodeApiClient::class, $client);

        $this->get(route('perfil.index'))
            ->assertOk()
            ->assertSee('Docente')
            ->assertDontSee('Requisitante');
    }
}
