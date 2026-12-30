<?php

namespace App\Services;

use App\Exceptions\NodeApiException;
use Carbon\Carbon;
use RuntimeException;

/**
 * Reservas de quem tem a sessão iniciada, prontas a mostrar nas páginas.
 */
class ReservaUtilizador
{
    private const PENDENTE = 1;
    private const AUTORIZADA = 2;
    private const NAO_AUTORIZADA = 3;
    private const EM_ATRASO = 4;
    private const CONCLUIDA = 5;
    private const CONCLUIDA_FORA_DE_PRAZO = 6;
    private const ENTREGUE = 7;
    private const DEVOLVIDA = 8;
    private const DEVOLVIDA_FORA_DE_PRAZO = 9;
    private const CANCELADA = 10;

    private const CORES = [
        self::PENDENTE => 'is-pendente',
        self::AUTORIZADA => 'is-curso',
        self::NAO_AUTORIZADA => 'is-recusada',
        self::EM_ATRASO => 'is-recusada',
        self::CONCLUIDA => 'is-concluida',
        self::CONCLUIDA_FORA_DE_PRAZO => 'is-atrasada',
        self::ENTREGUE => 'is-curso',
        self::DEVOLVIDA => 'is-concluida',
        self::DEVOLVIDA_FORA_DE_PRAZO => 'is-atrasada',
        self::CANCELADA => 'is-recusada',
    ];

    // Grupos dos números do perfil. O que não está aqui conta em "Em curso"
    private const GRUPOS = [
        self::PENDENTE => 'pendentes',
        self::CONCLUIDA => 'concluidas',
        self::CONCLUIDA_FORA_DE_PRAZO => 'concluidas',
        self::DEVOLVIDA => 'concluidas',
        self::DEVOLVIDA_FORA_DE_PRAZO => 'concluidas',
        self::CANCELADA => 'canceladas',
        self::NAO_AUTORIZADA => 'canceladas',
    ];

    /**
     * Quantas reservas há em cada grupo. Espera pouco pela API, porque o perfil abre sem estes números.
     */
    public static function contagens()
    {
        $contagens = ['pendentes' => 0, 'curso' => 0, 'concluidas' => 0, 'canceladas' => 0];
        $response = app(NodeApiClient::class)->getAsUser('reservas/historico', [], 2);
        foreach ($response['data'] as $row) {
            $contagens[self::GRUPOS[(int) $row['reserve_state_id']] ?? 'curso']++;
        }

        return $contagens;
    }

    /**
     * Todas as reservas, da mais recente para a mais antiga.
     */
    public static function todas()
    {
        return collect(self::historico())->map(function ($row) {
            return self::montar($row, self::linhasDoHistorico($row));
        });
    }

    /**
     * Uma reserva. A API responde 404 quando não existe ou é de outra pessoa.
     */
    public static function uma($id)
    {
        // O histórico vem primeiro porque é ele que passa as reservas a "Em Atraso".
        // Também traz a data do pedido, o centro de custos e as datas reais, que não vêm no detalhe
        try {
            $extra = collect(self::historico())->firstWhere('id', (int) $id) ?: [];
        } catch (NodeApiException $exception) {
            // Só quando a API responde com erro. Se nem responde, não vale a pena esperar outra vez pelo detalhe
            $extra = [];
        }

        $response = app(NodeApiClient::class)->getAsUser('reservas/' . (int) $id);
        $data = $response['data'];

        $linhas = [];
        foreach ([[$data['kits'] ?? [], true], [$data['itens'] ?? [], false]] as [$grupo, $kit]) {
            foreach ($grupo as $linha) {
                $linhas[] = self::linha($linha['nome'], $linha['quantidade'], $linha['price_day'], $linha['image'] ?? null, $kit);
            }
        }

        $reserva = self::montar(array_merge($extra, $data), $linhas);
        $reserva->centro = self::nomeDoCentro($extra['cost_center_id'] ?? null);

        return $reserva;
    }

    /**
     * O pedido tal como estava no carrinho, para quando não dá para ir buscar a reserva à API.
     */
    public static function doCarrinho(array $pedido)
    {
        $linhas = [];
        foreach ([[$pedido['kits'] ?? [], true], [$pedido['items'] ?? [], false]] as [$grupo, $kit]) {
            foreach ($grupo as $linha) {
                $linhas[] = self::linha(
                    $linha['name'] ?? 'Equipamento',
                    $linha['quantity'] ?? 1,
                    $linha['price_day'] ?? $linha['price'] ?? 0,
                    $linha['image'] ?? null,
                    $kit
                );
            }
        }

        return self::montar($pedido, $linhas);
    }

    private static function historico()
    {
        $response = app(NodeApiClient::class)->getAsUser('reservas/historico');

        return isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
    }

    private static function linhasDoHistorico(array $row)
    {
        $linhas = [];
        foreach ($row['kit_reserves'] ?? [] as $linha) {
            if (!empty($linha['kit'])) {
                $linhas[] = self::linha($linha['kit']['name'], $linha['quantity'] ?? 1, $linha['kit']['price_day'] ?? 0, $linha['kit']['image'] ?? null, true);
            }
        }
        foreach ($row['item_reserves'] ?? [] as $linha) {
            if (!empty($linha['item'])) {
                $linhas[] = self::linha($linha['item']['nome'], $linha['quantity'] ?? 1, $linha['item']['price_day'] ?? 0, $linha['item']['image'] ?? null, false);
            }
        }

        return $linhas;
    }

    private static function linha($nome, $quantidade, $preco, $imagem, $kit)
    {
        return (object) [
            'nome' => $nome,
            'quantidade' => (int) $quantidade,
            'preco' => (float) $preco,
            'imagem' => $imagem,
            'kit' => $kit,
        ];
    }

    private static function montar(array $dados, array $linhas)
    {
        $periodo = PeriodoReserva::de($dados['start_date'], $dados['end_date'], $dados['ciclica_id'] ?? 1);
        $estado = (int) ($dados['reserve_state_id'] ?? self::PENDENTE);

        $soma = 0;
        foreach ($linhas as $linha) {
            $linha->total = $linha->preco * $linha->quantidade * count($periodo->dias);
            $soma += $linha->total;
        }

        $reserva = (object) [
            'id' => $dados['id'] ?? null,
            'descricao' => $dados['description'] ?? '',
            'estado' => $estado,
            'estadoTexto' => $dados['estado'] ?? $dados['reserve_state']['description'] ?? 'Pendente',
            'estadoCor' => self::CORES[$estado] ?? '',
            'pendente' => $estado === self::PENDENTE,
            'periodo' => $periodo,
            'criada' => self::data($dados['created_at'] ?? null),
            'entregue' => self::data($dados['delivery_date'] ?? null),
            'devolvida' => self::data($dados['return_date'] ?? null),
            'centro' => null,
            'linhas' => $linhas,
            'nomes' => self::nomes($linhas),
            'total' => is_numeric($dados['estimated_cost'] ?? null) ? (float) $dados['estimated_cost'] : $soma,
        ];
        $reserva->passos = self::passos($reserva);

        return $reserva;
    }

    private static function data($valor)
    {
        return $valor ? Carbon::parse($valor) : null;
    }

    // "Canon, 2 × Unidade de flash e Tripé"
    private static function nomes(array $linhas)
    {
        $nomes = array_map(function ($linha) {
            return ($linha->quantidade > 1 ? $linha->quantidade . ' × ' : '') . $linha->nome;
        }, $linhas);
        $ultimo = array_pop($nomes);

        return $nomes ? implode(', ', $nomes) . ' e ' . $ultimo : (string) $ultimo;
    }

    private static function nomeDoCentro($id)
    {
        if (!$id) {
            return null;
        }
        try {
            $response = app(NodeApiClient::class)->getAsUser('centros-custo');
        } catch (RuntimeException $exception) {
            return null;
        }

        // A API só devolve os centros ativos
        return collect($response['data'] ?? [])->firstWhere('id', (int) $id)['name'] ?? null;
    }

    /**
     * Os quatro passos do topo: [nome, nota, tipo].
     * Tipos: feito, atual, aviso (feito fora de prazo), erro, espera e anulado.
     */
    private static function passos($reserva)
    {
        $inicio = $reserva->periodo->inicio->format('d/m/Y');
        $fim = $reserva->periodo->fim->format('d/m/Y');
        $entregue = $reserva->entregue ? $reserva->entregue->format('d/m/Y') : 'Entregue';
        $devolvida = $reserva->devolvida ? $reserva->devolvida->format('d/m/Y') : 'Devolvido';

        $decisao = ['Decisão', 'Autorizada', 'feito'];
        $entrega = ['Entrega', $entregue, 'feito'];

        switch ($reserva->estado) {
            case self::PENDENTE:
                $decisao = ['Decisão', 'À espera do LIA', 'atual'];
                $entrega = ['Entrega', $inicio, 'espera'];
                $devolucao = ['Devolução', $fim, 'espera'];
                break;
            case self::AUTORIZADA:
                $entrega = ['Entrega', $inicio, 'atual'];
                $devolucao = ['Devolução', $fim, 'espera'];
                break;
            case self::ENTREGUE:
                $devolucao = ['Devolução', 'Até ' . $fim, 'atual'];
                break;
            case self::EM_ATRASO:
                $devolucao = ['Devolução', 'Era até ' . $fim, 'erro'];
                break;
            case self::DEVOLVIDA:
            case self::CONCLUIDA:
                $devolucao = ['Devolução', $devolvida, 'feito'];
                break;
            case self::DEVOLVIDA_FORA_DE_PRAZO:
            case self::CONCLUIDA_FORA_DE_PRAZO:
                $devolucao = ['Devolução', $devolvida . ', fora de prazo', 'aviso'];
                break;
            case self::CANCELADA:
                if ($reserva->entregue) {
                    $devolucao = ['Devolução', 'Cancelada', 'erro'];
                    break;
                }
                // Sem entrega, a API não diz se já tinha sido autorizada
                $decisao = ['Decisão', 'Cancelada', 'erro'];
                $entrega = ['Entrega', 'Sem efeito', 'anulado'];
                $devolucao = ['Devolução', 'Sem efeito', 'anulado'];
                break;
            case self::NAO_AUTORIZADA:
                $decisao = ['Decisão', 'Não autorizada', 'erro'];
                $entrega = ['Entrega', 'Sem efeito', 'anulado'];
                $devolucao = ['Devolução', 'Sem efeito', 'anulado'];
                break;
            default:
                // Um estado novo na base de dados: não se adivinha em que passo está
                return [];
        }

        $hoje = Carbon::now('Europe/Lisbon')->format('d/m/Y');
        $pedido = $reserva->criada ? $reserva->criada->format('d/m/Y') : '';

        return [
            ['Pedido', $pedido === $hoje ? 'Hoje' : $pedido, 'feito'],
            $decisao,
            $entrega,
            $devolucao,
        ];
    }
}
