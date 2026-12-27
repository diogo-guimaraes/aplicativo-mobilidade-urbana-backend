<?php

namespace App\Http\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Models\AcordoPagamento;
use App\Services\AcordoPagamentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Acordos de pagamento (corrida em dinheiro não paga) que a gestão precisa decidir:
 * o passageiro discordou ou ignorou o pedido de confirmação do motorista.
 */
class AcordosPagamentoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'situacao' => ['nullable', Rule::in(['analise', 'aguardando', 'confirmado', 'decidido', 'todos'])],
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $consulta = AcordoPagamento::query()
            ->with([
                'corrida:id,codigo_corrida,tempo_final',
                'motorista:id,name',
                'passageiro:id,name,cpf',
            ])
            ->when(($dados['situacao'] ?? 'analise') === 'analise', fn ($q) => $q->whereIn('status', AcordoPagamento::PARA_ANALISE))
            ->when(($dados['situacao'] ?? null) === 'aguardando', fn ($q) => $q->where('status', AcordoPagamento::AGUARDANDO))
            ->when(($dados['situacao'] ?? null) === 'confirmado', fn ($q) => $q->where('status', AcordoPagamento::CONFIRMADO))
            ->when(($dados['situacao'] ?? null) === 'decidido', fn ($q) => $q->whereIn('status', [AcordoPagamento::APROVADO, AcordoPagamento::RECUSADO]))
            ->orderByDesc('id');

        $registros = $consulta->paginate($dados['per_page'] ?? 20)->through(fn (AcordoPagamento $acordo) => [
            ...$acordo->paraApp(),
            'codigo_corrida' => $acordo->corrida?->codigo_corrida,
            'motorista' => $acordo->motorista === null ? null : ['id' => $acordo->motorista->id, 'nome' => $acordo->motorista->name],
            'passageiro' => $acordo->passageiro === null ? null : ['id' => $acordo->passageiro->id, 'nome' => $acordo->passageiro->name],
            'sem_confirmacao_em' => $acordo->sem_confirmacao_em?->toIso8601String(),
            'respondido_em' => $acordo->respondido_em?->toIso8601String(),
            'criado_em' => $acordo->created_at?->toIso8601String(),
        ]);

        return response()->json([
            ...$registros->toArray(),
            'resumo' => ['em_analise' => AcordoPagamento::whereIn('status', AcordoPagamento::PARA_ANALISE)->count()],
        ]);
    }

    public function aprovar(Request $request, int $acordo, AcordoPagamentoService $servico): JsonResponse
    {
        return $this->decidir($request, fn (?string $obs) => $servico->aprovar($acordo, (int) $request->user()->id, $obs));
    }

    public function recusar(Request $request, int $acordo, AcordoPagamentoService $servico): JsonResponse
    {
        return $this->decidir($request, fn (?string $obs) => $servico->recusar($acordo, (int) $request->user()->id, $obs));
    }

    private function decidir(Request $request, callable $acao): JsonResponse
    {
        $dados = $request->validate(['observacao' => 'nullable|string|max:500']);

        try {
            $acordo = $acao($dados['observacao'] ?? null);
        } catch (RuntimeException $excecao) {
            $codigo = in_array($excecao->getCode(), [404, 409, 422], true) ? (int) $excecao->getCode() : 422;

            return response()->json(['message' => $excecao->getMessage()], $codigo);
        }

        return response()->json($acordo->paraApp());
    }
}
