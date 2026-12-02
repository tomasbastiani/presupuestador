<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class QuotePolicy
{
    public function view(User $user, Quote $quote): bool
    {
        return (int) $user->company_id === (int) $quote->company_id;
    }

    /** Editar partidas, líneas y datos: solo borradores de la propia empresa. */
    public function update(User $user, Quote $quote): Response
    {
        if ((int) $user->company_id !== (int) $quote->company_id) {
            return Response::denyAsNotFound();
        }

        return $quote->isEditable()
            ? Response::allow()
            : Response::deny('Solo se pueden editar presupuestos en borrador. Creá una nueva versión para modificarlo.');
    }

    public function manage(User $user, Quote $quote): bool
    {
        return (int) $user->company_id === (int) $quote->company_id;
    }
}
