<?php

namespace App\Services;

/**
 * O que o perfil precisa de ter para fazer reservas.
 * O carrinho e o "Editar perfil" usam estas regras; o lia.js recebe-as por regras().
 */
class PerfilReserva
{
    public const TIPOS = [
        1 => 'Aluno',
        2 => 'Docente',
        3 => 'Funcionário',
        4 => 'Outro',
    ];

    private const ALUNO = '1';
    private const TELEMOVEL = '^\d{9}$';
    private const VISITANTE = 6;

    public static function completo($user)
    {
        $passos = self::passos($user->tipo_user, $user->curso, $user->n_aluno, $user->phone);

        return !in_array(false, $passos, true) && !self::visitante($user);
    }

    /**
     * Cada passo com true (feito) ou false (falta).
     */
    public static function passos($tipo, $curso, $numero, $telemovel)
    {
        return [
            'tipo' => self::tipoValido($tipo),
            'curso' => !self::aluno($tipo) || (self::texto($curso) !== '' && self::texto($numero) !== ''),
            'telemovel' => preg_match('/' . self::TELEMOVEL . '/', self::texto($telemovel)) === 1,
        ];
    }

    public static function tipoValido($tipo)
    {
        return in_array(self::texto($tipo), array_map('strval', array_keys(self::TIPOS)), true);
    }

    public static function aluno($tipo)
    {
        return self::texto($tipo) === self::ALUNO;
    }

    /**
     * Um visitante não pode reservar. A API muda-lhe o acesso quando guarda o perfil.
     */
    public static function visitante($user)
    {
        return (int) $user->user_type_id === self::VISITANTE;
    }

    /**
     * As mesmas regras para o lia.js, que atualiza a lista enquanto se escreve.
     */
    public static function regras()
    {
        return [
            'tipos' => array_map('strval', array_keys(self::TIPOS)),
            'aluno' => self::ALUNO,
            'telemovel' => self::TELEMOVEL,
        ];
    }

    private static function texto($valor)
    {
        return is_scalar($valor) ? trim((string) $valor) : '';
    }
}
