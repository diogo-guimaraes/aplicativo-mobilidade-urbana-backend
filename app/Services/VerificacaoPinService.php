<?php

namespace App\Services;

use App\Models\Corrida;
use App\Models\Motorista;
use App\Models\Passageiro;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Verificação com PIN (Central de Segurança). Quando passageiro ou motorista
 * pedem, a corrida ganha um código de 4 dígitos no aceite: o passageiro o vê no
 * app e o motorista só inicia a corrida depois de digitá-lo. Se o passageiro não
 * achar o código, vale também os 4 últimos dígitos do telefone cadastrado dele.
 */
class VerificacaoPinService
{
    public const DESATIVADO = 'desativado';

    public const TODAS = 'todas';

    public const NOTURNAS = 'noturnas';

    public const MODOS = [self::DESATIVADO, self::TODAS, self::NOTURNAS];

    // janela das "corridas noturnas": das 21h às 6h, no horário local
    private const NOITE_COMECA = 21;

    private const NOITE_TERMINA = 6;

    public const MAXIMO_DE_ERROS = 5;

    /** O modo vale para uma corrida aceita nesse horário? */
    public function modoVale(?string $modo, CarbonInterface $quando): bool
    {
        if ($modo === self::TODAS) {
            return true;
        }

        if ($modo !== self::NOTURNAS) {
            return false;
        }

        $hora = $quando->copy()->setTimezone(config('ganhos.timezone', 'America/Porto_Velho'))->hour;

        return $hora >= self::NOITE_COMECA || $hora < self::NOITE_TERMINA;
    }

    /** Passageiro ou motorista da corrida pediu o PIN para este horário? */
    public function exigida(Corrida $corrida, CarbonInterface $quando): bool
    {
        $modos = [
            Passageiro::query()->whereKey($corrida->passageiro_id)->value('pin_verificacao_modo'),
            Motorista::query()->whereKey($corrida->motorista_id)->value('pin_verificacao_modo'),
        ];

        foreach ($modos as $modo) {
            if ($this->modoVale($modo, $quando)) {
                return true;
            }
        }

        return false;
    }

    /** Chamado no aceite (ver Corrida::booted): sorteia o código se alguém pediu. */
    public function prepararNoAceite(Corrida $corrida): void
    {
        if ($corrida->pin_verificacao !== null || ! $this->exigida($corrida, now())) {
            return;
        }

        $corrida->pin_verificacao = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $corrida->pin_tentativas = 0;
        $corrida->pin_verificado_em = null;
        $corrida->pin_verificado_com = null;
    }

    /** O código está esperando o motorista digitar? */
    public function pendente(Corrida $corrida): bool
    {
        return $corrida->pin_verificacao !== null && $corrida->pin_verificado_em === null;
    }

    /**
     * Confere o que o motorista digitou antes de iniciar a corrida. Erro conta
     * fora da transação de quem chama, para não se perder no rollback.
     *
     * @param  array{pin?: mixed, ultimos_digitos_telefone?: mixed}  $informado
     *
     * @throws RuntimeException
     */
    public function conferirAoIniciar(Motorista $motorista, int $corridaId, array $informado): void
    {
        $corrida = Corrida::query()->whereKey($corridaId)->first();

        if ($corrida === null || $corrida->motorista_id !== $motorista->id) {
            throw new RuntimeException('Corrida não encontrada.', 404);
        }

        if (! $this->pendente($corrida)) {
            return;
        }

        if ($corrida->pin_tentativas >= self::MAXIMO_DE_ERROS) {
            throw new RuntimeException('Muitas tentativas incorretas. Peça ajuda ao passageiro ou cancele a corrida.', 423);
        }

        $pin = $this->soDigitos($informado['pin'] ?? null);
        $ultimos = $this->soDigitos($informado['ultimos_digitos_telefone'] ?? null);

        if ($pin === '' && $ultimos === '') {
            throw new RuntimeException('Informe o código de verificação do passageiro.', 422);
        }

        $com = null;

        if ($pin !== '' && hash_equals((string) $corrida->pin_verificacao, $pin)) {
            $com = 'codigo';
        } elseif ($ultimos !== '' && $this->bateComOTelefone($corrida, $ultimos)) {
            $com = 'telefone';
        }

        if ($com === null) {
            Corrida::query()->whereKey($corrida->id)->increment('pin_tentativas');
            $restantes = max(0, self::MAXIMO_DE_ERROS - ($corrida->pin_tentativas + 1));

            throw new RuntimeException(
                $restantes > 0
                    ? "Código incorreto. Você tem mais {$restantes} ".($restantes === 1 ? 'tentativa' : 'tentativas').'.'
                    : 'Código incorreto. Muitas tentativas: peça ajuda ao passageiro ou cancele a corrida.',
                422
            );
        }

        Corrida::query()->whereKey($corrida->id)->update([
            'pin_verificado_em' => now(),
            'pin_verificado_com' => $com,
        ]);
    }

    private function bateComOTelefone(Corrida $corrida, string $ultimos): bool
    {
        $telefone = $this->soDigitos(Passageiro::query()->whereKey($corrida->passageiro_id)->value('telefone'));

        return strlen($ultimos) === 4 && strlen($telefone) >= 4 && hash_equals(substr($telefone, -4), $ultimos);
    }

    private function soDigitos(mixed $valor): string
    {
        return preg_replace('/\D/', '', is_scalar($valor) ? (string) $valor : '') ?? '';
    }
}
