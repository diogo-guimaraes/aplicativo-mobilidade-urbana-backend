<?php

namespace App\Http\Controllers\Pagamento;

use App\Http\Controllers\Controller;
use App\Services\AcordoPagamentoService;
use App\Support\PerfilLogado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * O passageiro responde ao acordo de pagamento que o motorista abriu: confirma
 * que não pagou (ou pagou só parte) ou discorda.
 */
class AcordoPagamentoPassageiroController extends Controller
{
    public function confirmar(Request $request, int $acordo, AcordoPagamentoService $servico): JsonResponse
    {
        return $this->responder($request, fn ($passageiro) => $servico->confirmar($passageiro, $acordo));
    }

    public function contestar(Request $request, int $acordo, AcordoPagamentoService $servico): JsonResponse
    {
        return $this->responder($request, fn ($passageiro) => $servico->contestar($passageiro, $acordo));
    }

    private function responder(Request $request, callable $acao): JsonResponse
    {
        $passageiro = PerfilLogado::passageiro($request);

        if ($passageiro === null) {
            return response()->json(['message' => 'Apenas o passageiro responde ao acordo.'], 403);
        }

        try {
            $acordo = $acao($passageiro);
        } catch (RuntimeException $excecao) {
            $codigo = in_array($excecao->getCode(), [403, 404, 409, 422], true) ? (int) $excecao->getCode() : 422;

            return response()->json(['message' => $excecao->getMessage()], $codigo);
        }

        return response()->json($acordo->paraApp());
    }
}
