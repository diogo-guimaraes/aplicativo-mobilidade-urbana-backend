<?php

use App\Http\Controllers\Pagamento\AcordoPagamentoPassageiroController;
use App\Http\Controllers\Pagamento\SituacaoPagamentoController;
use Illuminate\Support\Facades\Route;

// já dentro do grupo auth:jwt (ver routes/api.php)
Route::get('pagamentos/situacao', SituacaoPagamentoController::class);
// o passageiro responde ao acordo de pagamento aberto pelo motorista
Route::post('pagamentos/acordos/{acordo}/confirmar', [AcordoPagamentoPassageiroController::class, 'confirmar'])->whereNumber('acordo')->middleware('throttle:20,1,acordo-confirmar');
Route::post('pagamentos/acordos/{acordo}/contestar', [AcordoPagamentoPassageiroController::class, 'contestar'])->whereNumber('acordo')->middleware('throttle:20,1,acordo-contestar');
