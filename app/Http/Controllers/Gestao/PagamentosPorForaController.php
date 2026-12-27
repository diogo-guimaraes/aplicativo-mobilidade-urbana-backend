<?php

namespace App\Http\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Models\Corrida;
use App\Services\PagamentoCorridaService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Corridas pagas por fora do app (dinheiro) em que o motorista informou o valor
 * recebido: o que o passageiro não pagou (a plataforma pagou o motorista na hora
 * e cobra do passageiro) e o troco online que saiu do saldo do motorista.
 */
class PagamentosPorForaController extends Controller
{
    public function index(Request $request, PagamentoCorridaService $pagamento): JsonResponse
    {
        $dados = $request->validate([
            'search' => 'nullable|string|max:100',
            'tipo' => ['nullable', Rule::in(['nao_paga', 'troco_online'])],
            'situacao' => ['nullable', Rule::in(['pendente', 'quitado'])],
            'passageiro_id' => 'nullable|integer|min:1',
            'motorista_id' => 'nullable|integer|min:1',
            'data_inicio' => 'nullable|date_format:Y-m-d',
            'data_fim' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('data_inicio'), 'after_or_equal:data_inicio')],
            'timezone' => 'nullable|timezone:all',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $base = $this->consulta($dados);
        $registros = (clone $base)
            ->with([
                'passageiro' => fn ($q) => $q->withTrashed()->select('id', 'name', 'cpf'),
                'motorista' => fn ($q) => $q->withTrashed()->select('id', 'name'),
                'corrida_financeiro',
            ])
            ->orderByDesc('corridas.id')
            ->paginate($dados['per_page'] ?? 20)
            ->through(fn (Corrida $corrida) => $this->linha($corrida));

        // totais do mesmo filtro, sem a paginação
        $naoPagas = (clone $base)->whereNotNull('corridas.nao_paga_reportada_em');
        $resumo = [
            'adiantado_total' => round((float) (clone $naoPagas)->sum('corrida_financeiros.valor_adiantado_plataforma'), 2),
            'a_receber_dos_passageiros' => round((float) (clone $naoPagas)->where('corridas.status_pagamento', 'em_aberto')->sum('corrida_financeiros.valor_adiantado_plataforma'), 2),
            'recebido_dos_passageiros' => round((float) (clone $naoPagas)->where('corridas.status_pagamento', 'pago')->sum('corrida_financeiros.valor_adiantado_plataforma'), 2),
            'pendencias' => (clone $naoPagas)->where('corridas.status_pagamento', 'em_aberto')->count(),
            'troco_online_total' => round((float) (clone $base)->whereNotNull('corridas.troco_online_em')->sum('corrida_financeiros.troco_online_valor'), 2),
        ];

        // na ficha do passageiro: quanto ele tem de crédito (troco recebido, sobras) ao lado do que deve
        if (! empty($dados['passageiro_id'])) {
            $resumo['saldo_credito'] = $pagamento->saldoCredito((int) $dados['passageiro_id']);
        }

        return response()->json([...$registros->toArray(), 'resumo' => $resumo]);
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return Builder<Corrida>
     */
    private function consulta(array $dados): Builder
    {
        $consulta = Corrida::query()
            ->join('corrida_financeiros', 'corrida_financeiros.corrida_id', '=', 'corridas.id')
            ->select('corridas.*')
            ->where('corridas.metodo_pagamento', 'dinheiro')
            ->where('corridas.status_corrida', 'finalizada')
            ->where(fn (Builder $q) => $q
                ->whereNotNull('corridas.nao_paga_reportada_em')
                ->orWhereNotNull('corridas.troco_online_em'));

        if (($dados['tipo'] ?? null) === 'nao_paga') {
            $consulta->whereNotNull('corridas.nao_paga_reportada_em');
        } elseif (($dados['tipo'] ?? null) === 'troco_online') {
            $consulta->whereNotNull('corridas.troco_online_em');
        }

        if (($dados['situacao'] ?? null) === 'pendente') {
            $consulta->whereNotNull('corridas.nao_paga_reportada_em')->where('corridas.status_pagamento', 'em_aberto');
        } elseif (($dados['situacao'] ?? null) === 'quitado') {
            $consulta->whereNotNull('corridas.nao_paga_reportada_em')->where('corridas.status_pagamento', 'pago');
        }

        if (! empty($dados['passageiro_id'])) {
            $consulta->where('corridas.passageiro_id', $dados['passageiro_id']);
        }

        if (! empty($dados['motorista_id'])) {
            $consulta->where('corridas.motorista_id', $dados['motorista_id']);
        }

        if ($busca = trim($dados['search'] ?? '')) {
            $consulta->where(fn (Builder $q) => $q
                ->where('corridas.codigo_corrida', 'like', "%{$busca}%")
                ->orWhereHas('passageiro', fn (Builder $p) => $p->withTrashed()->where('name', 'like', "%{$busca}%"))
                ->orWhereHas('motorista', fn (Builder $m) => $m->withTrashed()->where('name', 'like', "%{$busca}%")));
        }

        $timezone = $dados['timezone'] ?? config('app.timezone');
        $quando = 'COALESCE(corridas.nao_paga_reportada_em, corridas.troco_online_em)';

        if (! empty($dados['data_inicio'])) {
            $consulta->whereRaw("{$quando} >= ?", [CarbonImmutable::parse($dados['data_inicio'], $timezone)->startOfDay()->utc()]);
        }

        if (! empty($dados['data_fim'])) {
            $consulta->whereRaw("{$quando} < ?", [CarbonImmutable::parse($dados['data_fim'], $timezone)->startOfDay()->addDay()->utc()]);
        }

        return $consulta;
    }

    /**
     * @return array<string, mixed>
     */
    private function linha(Corrida $corrida): array
    {
        $financeiro = $corrida->corrida_financeiro;
        $naoPaga = $corrida->nao_paga_reportada_em !== null;

        return [
            'id' => $corrida->id,
            'codigo_corrida' => $corrida->codigo_corrida,
            'tipo' => $naoPaga ? 'nao_paga' : 'troco_online',
            'situacao' => $naoPaga ? ($corrida->status_pagamento === 'pago' ? 'quitado' : 'pendente') : 'concluido',
            'passageiro' => $corrida->passageiro === null ? null : [
                'id' => $corrida->passageiro->id,
                'nome' => $corrida->passageiro->name,
                'cpf' => $corrida->passageiro->cpf,
            ],
            'motorista' => $corrida->motorista === null ? null : ['id' => $corrida->motorista->id, 'nome' => $corrida->motorista->name],
            'valor_corrida' => round((float) $financeiro?->valor_pago_passageiro, 2),
            'recebido_em_maos' => $financeiro?->valor_recebido_em_maos === null ? null : round((float) $financeiro->valor_recebido_em_maos, 2),
            // não paga: o que a plataforma adiantou e o passageiro deve; troco: o que saiu do saldo do motorista
            'valor' => round((float) ($naoPaga ? $financeiro?->valor_adiantado_plataforma : $financeiro?->troco_online_valor), 2),
            'registrado_em' => ($corrida->nao_paga_reportada_em ?? $corrida->troco_online_em)?->toIso8601String(),
        ];
    }
}
