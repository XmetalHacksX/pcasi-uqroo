<?php

namespace Tests\Feature;

use App\Enums\RolesEnum;
use App\Enums\StatusEnum;
use App\Models\Campus;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketGenderDetail;
use App\Models\TicketInfraDetail;
use App\Models\TicketSgcDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TicketWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Crear Roles Spatie
        Role::firstOrCreate(['name' => RolesEnum::SUPER_ADMIN->value, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => RolesEnum::ADMIN->value, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => RolesEnum::RESPONSABLE_SGC->value, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => RolesEnum::RESPONSABLE_GENERO->value, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value, 'guard_name' => 'web']);

        // Crear Estatus Reales
        Status::firstOrCreate(['id' => 1, 'name' => 'Nuevo', 'color' => 'danger', 'is_closed' => 0]);
        Status::firstOrCreate(['id' => 2, 'name' => 'Asignado', 'color' => 'warning', 'is_closed' => 0]);
        Status::firstOrCreate(['id' => 3, 'name' => 'En Proceso', 'color' => 'info', 'is_closed' => 0]);
        Status::firstOrCreate(['id' => 4, 'name' => 'Resuelto', 'color' => 'success', 'is_closed' => 1]);
        Status::firstOrCreate(['id' => 5, 'name' => 'Cancelado', 'color' => 'gray', 'is_closed' => 1]);
    }

    /** @test */
    public function it_generates_folios_automatically_by_group()
    {
        $reporter = User::factory()->create();

        // 1. SGC Ticket
        $sgcTicket = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'SGC',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        $this->assertStringStartsWith('SGC-' . now()->year . '-', $sgcTicket->folio);

        // 2. GENERO Ticket
        $generoTicket = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'GENERO',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        $this->assertStringStartsWith('GEN-' . now()->year . '-', $generoTicket->folio);

        // 3. INFRAESTRUCTURA Ticket
        $infraTicket = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'INFRAESTRUCTURA',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        $this->assertStringStartsWith('INFRA-' . now()->year . '-', $infraTicket->folio);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_resets_folio_sequence_every_year_and_continues_from_existing_max(): void
    {
        $reporter = User::factory()->create();

        // Simular que en 2026 ya existía el folio 400
        Ticket::create([
            'folio' => 'SGC-2026-0400',
            'reporter_id' => $reporter->id,
            'ticket_group' => 'SGC',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);

        \Illuminate\Support\Carbon::setTestNow('2026-12-31 23:55:00');
        $lastOf2026 = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'SGC',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        $this->assertSame('SGC-2026-0401', $lastOf2026->folio);

        // Al cambiar al 1 de enero de 2027 debe reiniciar en 0001
        \Illuminate\Support\Carbon::setTestNow('2027-01-01 00:05:00');
        $firstOf2027 = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'SGC',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        $secondOf2027 = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'SGC',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);

        $this->assertSame('SGC-2027-0001', $firstOf2027->folio);
        $this->assertSame('SGC-2027-0002', $secondOf2027->folio);

        \Illuminate\Support\Carbon::setTestNow();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_filters_and_summarizes_annual_ticket_counts(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RolesEnum::ADMIN->value);
        $reporter = User::factory()->create();

        \Illuminate\Support\Carbon::setTestNow('2025-06-15 12:00:00');
        Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'SGC',
            'status_id' => StatusEnum::RESUELTO->id(),
        ]);

        \Illuminate\Support\Carbon::setTestNow('2026-03-10 10:00:00');
        Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'INFRAESTRUCTURA',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'GENERO',
            'status_id' => StatusEnum::EN_PROCESO->id(),
        ]);

        \Illuminate\Support\Carbon::setTestNow();

        $this->assertSame(1, Ticket::forYear(2025)->count());
        $this->assertSame(2, Ticket::forYear(2026)->count());
        $this->assertArrayHasKey(2025, Ticket::availableYears());
        $this->assertArrayHasKey(2026, Ticket::availableYears());

        $this->actingAs($admin);
        $widget = new \App\Filament\Widgets\AnnualTicketsSummaryWidget();
        $summary = $widget->getAnnualSummary()->keyBy('year');

        $this->assertSame(2, $summary[2026]['total']);
        $this->assertSame(1, $summary[2026]['infraestructura']);
        $this->assertSame(1, $summary[2026]['genero']);
        $this->assertSame(1, $summary[2026]['nuevos']);
        $this->assertSame(1, $summary[2026]['en_atencion']);

        $this->assertSame(1, $summary[2025]['total']);
        $this->assertSame(1, $summary[2025]['sgc']);
        $this->assertSame(1, $summary[2025]['cerrados']);
    }

    /** @test */
    public function it_records_history_on_creation_and_updates()
    {
        $reporter = User::factory()->create();
        $this->actingAs($reporter);

        // 1. Historial de Creación
        $ticket = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'SGC',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);

        $this->assertDatabaseHas('ticket_histories', [
            'ticket_id' => $ticket->id,
            'action' => 'Creado',
        ]);

        // 2. Historial de Asignación
        $responsable = User::factory()->create();
        $ticket->update([
            'assigned_to_id' => $responsable->id,
            'status_id' => StatusEnum::ASIGNADO->id(),
        ]);

        $this->assertDatabaseHas('ticket_histories', [
            'ticket_id' => $ticket->id,
            'action' => 'Asignación',
            'new_value' => $responsable->name,
        ]);

        $this->assertDatabaseHas('ticket_histories', [
            'ticket_id' => $ticket->id,
            'action' => 'Cambio de Estado',
            'old_value' => 'Nuevo',
            'new_value' => 'Asignado',
        ]);
    }

    /** @test */
    public function it_restricts_cross_access_strictly_especially_for_genero()
    {
        $campusA = Campus::factory()->create(['name' => 'Campus Chetumal Bahía']);
        $campusB = Campus::factory()->create(['name' => 'Campus Playa del Carmen']);

        // Usuarios
        $userReporter = User::factory()->create();
        $userSgc = User::factory()->create();
        $userSgc->assignRole(RolesEnum::RESPONSABLE_SGC->value);
        $userSgc->campuses()->attach($campusA);

        $userInfra = User::factory()->create();
        $userInfra->assignRole(RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value);
        $userInfra->campuses()->attach($campusA);

        $userGeneroA = User::factory()->create();
        $userGeneroA->assignRole(RolesEnum::RESPONSABLE_GENERO->value);
        $userGeneroA->campuses()->attach($campusA);

        $userGeneroB = User::factory()->create();
        $userGeneroB->assignRole(RolesEnum::RESPONSABLE_GENERO->value);
        $userGeneroB->campuses()->attach($campusB);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(RolesEnum::SUPER_ADMIN->value);

        // Crear ticket de Género en Campus A
        $ticketGenero = Ticket::create([
            'reporter_id' => $userReporter->id,
            'ticket_group' => 'GENERO',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        TicketGenderDetail::create([
            'ticket_id' => $ticketGenero->id,
            'campus_id' => $campusA->id,
            'manifestation_type' => 'Acoso',
            'reported_person_name' => 'Persona X',
            'reported_person_type' => 'Externo',
            'chronological_narrative' => 'Narración',
        ]);

        // Verificaciones de Acceso (Policy view)
        
        // 1. Reportador del ticket: SÍ tiene acceso
        $this->assertTrue(Gate::forUser($userReporter)->allows('view', $ticketGenero));

        // 2. Super Admin SIN rol responsable_genero: NO tiene acceso a expedientes confidenciales de Género
        $this->assertFalse(Gate::forUser($superAdmin)->allows('view', $ticketGenero));

        // 3. Responsable de Género de Campus A (mismo campus): SÍ tiene acceso
        $this->assertTrue(Gate::forUser($userGeneroA)->allows('view', $ticketGenero));

        // 4. Responsable de Género de Campus B (diferente campus): NO tiene acceso (Aislado)
        $this->assertFalse(Gate::forUser($userGeneroB)->allows('view', $ticketGenero));

        // 5. Responsable de SGC (mismo campus pero diferente área): NO tiene acceso (Aislado)
        $this->assertFalse(Gate::forUser($userSgc)->allows('view', $ticketGenero));

        // 6. Responsable de Infraestructura (mismo campus pero diferente área): NO tiene acceso (Aislado)
        $this->assertFalse(Gate::forUser($userInfra)->allows('view', $ticketGenero));
    }
}
