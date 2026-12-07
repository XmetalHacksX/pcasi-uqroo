<?php

namespace App\Enums;

enum RolesEnum: string
{
    case SUPER_ADMIN = 'super_admin';
    case ADMIN = 'admin';
    case DIRECTIVO = 'directivo';
    case RESPONSABLE_SGC = 'responsable_sgc';
    case RESPONSABLE_GENERO = 'responsable_genero';
    case RESPONSABLE_INFRAESTRUCTURA = 'responsable_infraestructura';
    case USUARIO = 'usuario';

    /**
     * Roles con acceso a informes y estadísticas globales del sistema.
     *
     * @return array<int, string>
     */
    public static function globalReportRoles(): array
    {
        return [
            self::SUPER_ADMIN->value,
            self::ADMIN->value,
            self::DIRECTIVO->value,
        ];
    }

    /**
     * Roles operativos responsables de atender expedientes por área.
     *
     * @return array<int, string>
     */
    public static function responsibleRoles(): array
    {
        return [
            self::RESPONSABLE_SGC->value,
            self::RESPONSABLE_GENERO->value,
            self::RESPONSABLE_INFRAESTRUCTURA->value,
        ];
    }

    /**
     * Devuelve el rol responsable que corresponde a un grupo de ticket.
     */
    public static function forTicketGroup(string $group): ?self
    {
        return match (strtoupper($group)) {
            'SGC' => self::RESPONSABLE_SGC,
            'GENERO' => self::RESPONSABLE_GENERO,
            'INFRAESTRUCTURA' => self::RESPONSABLE_INFRAESTRUCTURA,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Administrador',
            self::ADMIN => 'Administrador del Sistema',
            self::DIRECTIVO => 'Directivo (Solo Informes)',
            self::RESPONSABLE_SGC => 'Responsable SGC',
            self::RESPONSABLE_GENERO => 'Responsable de Género',
            self::RESPONSABLE_INFRAESTRUCTURA => 'Responsable de Infraestructura',
            self::USUARIO => 'Usuario',
        };
    }
}
