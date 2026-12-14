<?php

declare(strict_types=1);

namespace App\Support;

use App\Mail\LectorBetaInvitacion;
use App\Models\Narracion;
use App\Models\Serie;
use App\Models\Subscriber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/** Invitación de lector beta: el mismo enlace de siempre, con caducidad que se renueva al reenviarla. */
class InvitacionBeta
{
    public static function caducidad(): Carbon
    {
        return now()->addDays((int) config('series.beta_caducidad_dias', 30));
    }

    /** Envía (o reenvía) la invitación y renueva su caducidad. Sirve la serie, o el capítulo si se indica. */
    public static function enviar(?Serie $serie, Subscriber $lector, ?Narracion $capitulo = null): Carbon
    {
        $caduca = self::caducidad();

        if ($capitulo) {
            $capitulo->lectoresBeta()->updateExistingPivot($lector->id, ['caduca_el' => $caduca]);
            $enlace = EnlaceBeta::narracion($capitulo, $lector);
        } else {
            $serie?->lectoresBeta()->updateExistingPivot($lector->id, ['caduca_el' => $caduca]);
            $enlace = EnlaceBeta::serie($serie, $lector);
        }

        Mail::to($lector->email)->send(new LectorBetaInvitacion($serie, $lector, $enlace, $capitulo, (string) auth()->user()?->name, $caduca));

        return $caduca;
    }
}
