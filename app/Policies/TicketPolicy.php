<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RolesEnum;
use App\Models\Ticket;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class TicketPolicy
{
    use HandlesAuthorization;

    /**
     * Directivos (solo informes) y Administradores del sistema no acceden al listado
     * operativo de expedientes ajenos; únicamente Super Admin, Responsables de área
     * y Usuarios (para sus propios reportes) ven el módulo de Tickets.
     */
    public function viewAny(AuthUser $authUser): bool
    {
        if ($authUser->hasAnyRole([
            RolesEnum::SUPER_ADMIN->value,
            RolesEnum::RESPONSABLE_SGC->value,
            RolesEnum::RESPONSABLE_GENERO->value,
            RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value,
            RolesEnum::USUARIO->value,
        ])) {
            return true;
        }

        // Directivo y Admin sin rol operativo: solo ven Dashboard de informes (y catálogos en el caso de Admin)
        if ($authUser->hasAnyRole([RolesEnum::DIRECTIVO->value, RolesEnum::ADMIN->value])) {
            return false;
        }

        return $authUser->can('ViewAny:Ticket');
    }

    public function view(AuthUser $authUser, Ticket $ticket): bool
    {
        return $this->userHasAccessToTicket($authUser, $ticket);
    }

    public function create(AuthUser $authUser): bool
    {
        // El perfil Directivo es exclusivamente de consulta de informes
        if (
            $authUser->hasRole(RolesEnum::DIRECTIVO->value)
            && ! $authUser->hasAnyRole([
                RolesEnum::SUPER_ADMIN->value,
                RolesEnum::USUARIO->value,
                ...RolesEnum::responsibleRoles(),
            ])
        ) {
            return false;
        }

        return true;
    }

    public function update(AuthUser $authUser, Ticket $ticket): bool
    {
        return $this->canManageTicket($authUser, $ticket);
    }

    /**
     * Determina si el usuario puede autoasignarse o reasignar el ticket a otro responsable.
     */
    public function assign(AuthUser $authUser, Ticket $ticket): bool
    {
        return $this->canManageTicket($authUser, $ticket);
    }

    /**
     * Determina si el usuario puede escribir y leer notas internas de seguimiento.
     */
    public function addInternalNote(AuthUser $authUser, Ticket $ticket): bool
    {
        return $this->canManageTicket($authUser, $ticket);
    }

    /**
     * Valida de manera estricta si un usuario tiene acceso de consulta a un expediente,
     * aplicando principio de mínimo privilegio y aislamiento estricto para GÉNERO.
     */
    private function userHasAccessToTicket(AuthUser $authUser, Ticket $ticket): bool
    {
        // 1. El reportador siempre tiene acceso a su propio ticket
        if ($authUser->id === $ticket->reporter_id) {
            return true;
        }

        return $this->canManageTicket($authUser, $ticket);
    }

    /**
     * Valida si el usuario tiene autoridad operativa (responsable del área+campus,
     * o super_admin en áreas no confidenciales).
     *
     * Los casos de GÉNERO están blindados: ni siquiera admin, directivo o super_admin
     * pueden abrirlos si no poseen explícitamente el rol responsable_genero y el campus.
     */
    public function canManageTicket(AuthUser $authUser, Ticket $ticket): bool
    {
        $campusIds = $authUser->campuses()->pluck('campuses.id')->toArray();

        // 1. GÉNERO: aislamiento estricto (solo responsable_genero del campus correspondiente)
        if ($ticket->ticket_group === 'GENERO') {
            if (! $authUser->hasRole(RolesEnum::RESPONSABLE_GENERO->value)) {
                return false;
            }

            $detail = $ticket->ticketGenderDetail;
            if (! $detail) {
                return false;
            }

            return in_array($detail->campus_id, $campusIds)
                || ($detail->department && in_array($detail->department->campus_id, $campusIds))
                || ($detail->academicDivision && in_array($detail->academicDivision->campus_id, $campusIds));
        }

        // 2. Super Admin puede supervisar y gestionar SGC e Infraestructura
        if ($authUser->hasRole(RolesEnum::SUPER_ADMIN->value)) {
            return true;
        }

        // 3. Infraestructura: solo responsable_infraestructura del campus
        if ($ticket->ticket_group === 'INFRAESTRUCTURA') {
            if (! $authUser->hasRole(RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value)) {
                return false;
            }

            $detail = $ticket->ticketInfraDetail;
            if (! $detail) {
                return false;
            }

            return in_array($detail->campus_id, $campusIds);
        }

        // 4. SGC: solo responsable_sgc del campus
        if ($ticket->ticket_group === 'SGC') {
            if (! $authUser->hasRole(RolesEnum::RESPONSABLE_SGC->value)) {
                return false;
            }

            $detail = $ticket->ticketSgcDetail;
            if (! $detail) {
                return false;
            }

            return ($detail->department && in_array($detail->department->campus_id, $campusIds))
                || ($detail->academicDivision && in_array($detail->academicDivision->campus_id, $campusIds));
        }

        return false;
    }

    public function delete(AuthUser $authUser, Ticket $ticket): bool
    {
        if ($ticket->ticket_group === 'GENERO') {
            return false;
        }

        return $authUser->hasRole(RolesEnum::SUPER_ADMIN->value);
    }

    public function restore(AuthUser $authUser, Ticket $ticket): bool
    {
        if ($ticket->ticket_group === 'GENERO') {
            return false;
        }

        return $authUser->hasRole(RolesEnum::SUPER_ADMIN->value);
    }

    public function forceDelete(AuthUser $authUser, Ticket $ticket): bool
    {
        return false;
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return false;
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->hasRole(RolesEnum::SUPER_ADMIN->value);
    }

    public function replicate(AuthUser $authUser, Ticket $ticket): bool
    {
        return false;
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->hasRole(RolesEnum::SUPER_ADMIN->value);
    }
}
