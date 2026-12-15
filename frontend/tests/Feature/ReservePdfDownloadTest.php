<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ReserveController;
use App\Models\User;
use App\Services\NodeApiClient;
use Illuminate\Support\Facades\Auth;
use Mockery;
use Tests\TestCase;

class ReservePdfDownloadTest extends TestCase
{
    public function test_admin_can_download_a_reservation_pdf()
    {
        $user = new User();
        $user->id = 7;
        $user->name = 'Gestor';
        $user->email = 'gestor@example.test';
        $user->phone = '912345678';
        $user->user_type_id = 1;
        Auth::login($user);

        $client = Mockery::mock(NodeApiClient::class);
        $client->shouldReceive('getAsUser')
            ->once()
            ->with('admin/reservas/5')
            ->andReturn([
                'data' => [
                    'reserve' => [
                        'user' => [
                            'name' => 'Utilizador',
                            'email' => 'utilizador@example.test',
                            'phone' => '912345679',
                        ],
                        'costCenter' => ['name' => 'Centro de teste'],
                        'description' => 'Teste PDF',
                        'start_date' => '2026-12-15',
                        'end_date' => '2026-12-16',
                        'cost' => 0,
                        'estimated_cost' => 49.98,
                    ],
                    'reserve_kits' => [[
                        'quantity' => 1,
                        'kit' => [
                            'name' => 'Kit vídeo',
                            'description' => 'Conjunto de teste',
                            'price_day' => '20.00',
                        ],
                        'assigned_unities' => [],
                    ]],
                    'kits' => [],
                    'reserve_itens' => [[
                        'quantity' => 1,
                        'item' => [
                            'nome' => 'Câmara',
                            'model' => 'X1',
                            'price_day' => '4.99',
                        ],
                        'assigned_unities' => [],
                    ]],
                    'itens' => [],
                ],
            ]);
        $this->app->instance(NodeApiClient::class, $client);

        $response = app(ReserveController::class)->PDFDownload(5);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame(
            'attachment; filename="Requisicao.pdf"',
            $response->headers->get('Content-Disposition')
        );
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }
}
