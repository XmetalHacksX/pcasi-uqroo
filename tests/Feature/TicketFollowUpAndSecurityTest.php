<?php

namespace Tests\Feature;

use App\Casts\SafeEncryptedString;
use App\Enums\RolesEnum;
use App\Enums\StatusEnum;
use App\Filament\Resources\Tickets\Widgets\TicketFollowUpWidget;
use App\Filament\Widgets\AnnualTicketsSummaryWidget;
use App\Filament\Widgets\TicketsByTypeChart;
use App\Filament\Widgets\TicketsStatusChart;
use App\Mail\TicketReportMail;
use App\Models\Building;
use App\Models\Campus;
use App\Models\Department;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketGenderDetail;
use App\Models\TicketInfraDetail;
use App\Models\TicketSgcDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TicketFollowUpAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (RolesEnum::cases() as $role) {
            Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web']);
        }

        Status::firstOrCreate(['id' => 1, 'name' => 'Nuevo', 'color' => 'danger', 'is_closed' => 0]);
        Status::firstOrCreate(['id' => 2, 'name' => 'Asignado', 'color' => 'warning', 'is_closed' => 0]);
        Status::firstOrCreate(['id' => 3, 'name' => 'En Proceso', 'color' => 'info', 'is_closed' => 0]);
        Status::firstOrCreate(['id' => 4, 'name' => 'Resuelto', 'color' => 'success', 'is_closed' => 1]);
        Status::firstOrCreate(['id' => 5, 'name' => 'Cancelado', 'color' => 'gray', 'is_closed' => 1]);
    }

    #[Test]
    public function chat_follow_up_allows_two_way_messages_and_hides_internal_notes_from_reporter(): void
    {
        $campus = Campus::factory()->create();
        $building = Building::factory()->create(['campus_id' => $campus->id]);
        $reporter = User::factory()->create();
        $reporter->assignRole(RolesEnum::USUARIO->value);

        $responsable = User::factory()->create();
        $responsable->assignRole(RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value);
        $responsable->campuses()->attach($campus);

        $ticket = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'INFRAESTRUCTURA',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        TicketInfraDetail::create([
            'ticket_id' => $ticket->id,
            'campus_id' => $campus->id,
            'building_id' => $building->id,
            'issue_type' => 'Mantenimiento',
            'description' => 'Fuga de agua en el pasillo',
        ]);

        // 1. Responsable envía respuesta pública y nota interna
        $this->actingAs($responsable);
        $widget = new TicketFollowUpWidget();
        $widget->record = $ticket;
        $widget->message = 'Ahorita está en proceso su reporte, ya va el equipo técnico.';
        $widget->isInternal = false;
        $widget->sendMessage();

        $widget->message = 'Nota interna: coordinar con mantenimiento eléctrico.';
        $widget->isInternal = true;
        $widget->sendMessage();

        $this->assertCount(2, $widget->getComments());

        // 2. Reportador solo ve el mensaje público (jamás la nota interna) y no puede forjar notas internas
        $this->actingAs($reporter);
        $reporterWidget = new TicketFollowUpWidget();
        $reporterWidget->record = $ticket;

        $visibleToReporter = $reporterWidget->getComments();
        $this->assertCount(1, $visibleToReporter);
        $this->assertSame('Ahorita está en proceso su reporte, ya va el equipo técnico.', $visibleToReporter->first()->body);

        $reporterWidget->message = 'Muchas gracias, quedo pendiente.';
        $reporterWidget->isInternal = true; // Intento de forzar nota interna
        $reporterWidget->sendMessage();

        $latest = TicketComment::latest('id')->first();
        $this->assertFalse($latest->is_internal);
        $this->assertSame('Muchas gracias, quedo pendiente.', $latest->body);

        // El historial registra eventos de seguimiento sin exponer notas internas al reportador
        $this->assertTrue($reporterWidget->getHistories()->pluck('action')->contains('Seguimiento'));
        $this->assertFalse($reporterWidget->getHistories()->pluck('action')->contains('Nota interna'));
    }

    #[Test]
    public function eligible_assignees_restricts_delegation_to_active_responsibles_of_same_area_and_campus(): void
    {
        $campusA = Campus::factory()->create();
        $campusB = Campus::factory()->create();
        $departmentA = Department::factory()->create(['campus_id' => $campusA->id]);

        $reporter = User::factory()->create();

        $respSgcA1 = User::factory()->create(['name' => 'Responsable SGC A1', 'is_active' => true]);
        $respSgcA1->assignRole(RolesEnum::RESPONSABLE_SGC->value);
        $respSgcA1->campuses()->attach($campusA);

        $respSgcA2 = User::factory()->create(['name' => 'Responsable SGC A2', 'is_active' => true]);
        $respSgcA2->assignRole(RolesEnum::RESPONSABLE_SGC->value);
        $respSgcA2->campuses()->attach($campusA);

        $respSgcInactive = User::factory()->create(['name' => 'Responsable SGC Inactivo', 'is_active' => false]);
        $respSgcInactive->assignRole(RolesEnum::RESPONSABLE_SGC->value);
        $respSgcInactive->campuses()->attach($campusA);

        $respSgcB = User::factory()->create(['name' => 'Responsable SGC B', 'is_active' => true]);
        $respSgcB->assignRole(RolesEnum::RESPONSABLE_SGC->value);
        $respSgcB->campuses()->attach($campusB);

        $respInfraA = User::factory()->create(['name' => 'Responsable Infra A', 'is_active' => true]);
        $respInfraA->assignRole(RolesEnum::RESPONSABLE_INFRAESTRUCTURA->value);
        $respInfraA->campuses()->attach($campusA);

        $ticketSgc = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'SGC',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        TicketSgcDetail::create([
            'ticket_id' => $ticketSgc->id,
            'department_id' => $departmentA->id,
            'classification' => 'Queja',
            'description' => 'Atención lenta en ventanilla',
        ]);

        $eligibleIds = $ticketSgc->fresh()->eligibleAssignees()->pluck('id')->all();

        $this->assertContains($respSgcA1->id, $eligibleIds);
        $this->assertContains($respSgcA2->id, $eligibleIds);
        $this->assertNotContains($respSgcInactive->id, $eligibleIds);
        $this->assertNotContains($respSgcB->id, $eligibleIds);
        $this->assertNotContains($respInfraA->id, $eligibleIds);

        // Responsable A1 puede autoasignarse y delegar a Responsable A2
        $this->assertTrue(Gate::forUser($respSgcA1)->allows('assign', $ticketSgc));
        $this->assertFalse(Gate::forUser($respSgcB)->allows('assign', $ticketSgc));
        $this->assertFalse(Gate::forUser($respInfraA)->allows('assign', $ticketSgc));
    }

    #[Test]
    public function directivo_and_admin_see_global_reports_but_cannot_open_third_party_tickets(): void
    {
        $campus = Campus::factory()->create();
        $building = Building::factory()->create(['campus_id' => $campus->id]);
        $reporter = User::factory()->create();
        $reporter->assignRole(RolesEnum::USUARIO->value);

        $directivo = User::factory()->create();
        $directivo->assignRole(RolesEnum::DIRECTIVO->value);

        $admin = User::factory()->create();
        $admin->assignRole(RolesEnum::ADMIN->value);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(RolesEnum::SUPER_ADMIN->value);

        $ticketGenero = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'GENERO',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);
        TicketGenderDetail::create([
            'ticket_id' => $ticketGenero->id,
            'campus_id' => $campus->id,
            'manifestation_type' => 'Acoso',
            'reported_person_name' => 'Denunciado Confidencial',
            'reported_person_type' => 'Administrativo',
            'chronological_narrative' => 'Relato estrictamente confidencial',
        ]);

        $ticketInfra = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'INFRAESTRUCTURA',
            'status_id' => StatusEnum::EN_PROCESO->id(),
        ]);
        TicketInfraDetail::create([
            'ticket_id' => $ticketInfra->id,
            'campus_id' => $campus->id,
            'building_id' => $building->id,
            'issue_type' => 'Iluminación',
            'description' => 'Lámpara fundida',
        ]);

        // Directivo (Lic. Durán) y Admin: NO ven menú ni expedientes de terceros
        $this->assertFalse(Gate::forUser($directivo)->allows('viewAny', Ticket::class));
        $this->assertFalse(Gate::forUser($directivo)->allows('view', $ticketGenero));
        $this->assertFalse(Gate::forUser($directivo)->allows('view', $ticketInfra));

        $this->assertFalse(Gate::forUser($admin)->allows('viewAny', Ticket::class));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $ticketGenero));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $ticketInfra));

        // Super Admin: ve Infraestructura pero NO expedientes confidenciales de Género sin rol responsable_genero
        $this->assertTrue(Gate::forUser($superAdmin)->allows('view', $ticketInfra));
        $this->assertFalse(Gate::forUser($superAdmin)->allows('view', $ticketGenero));

        // Directivo SÍ accede a TODOS los informes y widgets globales
        $this->actingAs($directivo);
        $this->assertTrue(AnnualTicketsSummaryWidget::canView());
        $this->assertTrue(TicketsByTypeChart::canView());
        $this->assertTrue(TicketsStatusChart::canView());

        $summary = (new AnnualTicketsSummaryWidget())->getAnnualSummary()->first();
        $this->assertSame(2, $summary['total']);
        $this->assertSame(1, $summary['genero']);
        $this->assertSame(1, $summary['infraestructura']);
    }

    #[Test]
    public function gender_details_and_comments_are_encrypted_at_rest_and_legacy_rows_can_be_migrated(): void
    {
        $campus = Campus::factory()->create();
        $reporter = User::factory()->create();

        $ticket = Ticket::create([
            'reporter_id' => $reporter->id,
            'ticket_group' => 'GENERO',
            'status_id' => StatusEnum::NUEVO->id(),
        ]);

        $detail = TicketGenderDetail::create([
            'ticket_id' => $ticket->id,
            'campus_id' => $campus->id,
            'manifestation_type' => 'Hostigamiento',
            'reported_person_name' => 'Nombre Sensible',
            'reported_person_details' => 'Cargo Sensible',
            'reported_person_type' => 'Docente',
            'chronological_narrative' => 'Narrativa confidencial de los hechos',
            'extended_narrative' => 'Ampliación confidencial',
            'witnesses_details' => 'Testigo Juan Pérez',
            'communication_results' => 'Resultado reservado',
            'pregunta_dinamica_secreta' => 'Dato extra reservado',
        ]);

        $comment = TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $reporter->id,
            'body' => 'Mensaje confidencial de seguimiento',
            'is_internal' => false,
        ]);

        // En base de datos cruda NO existe texto plano
        $rawDetail = DB::table('ticket_gender_details')->where('id', $detail->id)->first();
        $this->assertNotSame('Nombre Sensible', $rawDetail->reported_person_name);
        $this->assertTrue(SafeEncryptedString::isEncryptedPayload($rawDetail->reported_person_name));
        $this->assertTrue(SafeEncryptedString::isEncryptedPayload($rawDetail->chronological_narrative));
        $this->assertTrue(SafeEncryptedString::isEncryptedPayload($rawDetail->witnesses_details));
        $this->assertTrue(SafeEncryptedString::isEncryptedPayload($rawDetail->extra_attributes));
        $this->assertStringNotContainsString('Dato extra reservado', $rawDetail->extra_attributes);

        $rawComment = DB::table('ticket_comments')->where('id', $comment->id)->first();
        $this->assertNotSame('Mensaje confidencial de seguimiento', $rawComment->body);
        $this->assertTrue(SafeEncryptedString::isEncryptedPayload($rawComment->body));

        // Al leer por Eloquent se descifra transparentemente
        $freshDetail = $detail->fresh();
        $this->assertSame('Nombre Sensible', $freshDetail->reported_person_name);
        $this->assertSame('Narrativa confidencial de los hechos', $freshDetail->chronological_narrative);
        $this->assertSame('Dato extra reservado', $freshDetail->extra_attributes['pregunta_dinamica_secreta']);
        $this->assertSame('Mensaje confidencial de seguimiento', $comment->fresh()->body);

        // Simular registro legado en texto plano y verificar lectura segura + comando de cifrado
        DB::table('ticket_gender_details')->where('id', $detail->id)->update([
            'reported_person_name' => 'Texto Legado Plano',
        ]);
        $this->assertSame('Texto Legado Plano', $detail->fresh()->reported_person_name);

        $this->artisan('security:encrypt-sensitive-data')->assertSuccessful();

        $migratedRaw = DB::table('ticket_gender_details')->where('id', $detail->id)->first();
        $this->assertTrue(SafeEncryptedString::isEncryptedPayload($migratedRaw->reported_person_name));
        $this->assertSame('Texto Legado Plano', $detail->fresh()->reported_person_name);

        // Correo para GÉNERO nunca adjunta PDF con narrativa sensible
        $mailGenero = new TicketReportMail($ticket->fresh());
        $this->assertSame([], $mailGenero->attachments());
    }
}
