<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Amplía columnas sensibles de ticket_gender_details para almacenar
     * cadenas cifradas en reposo (AES-256) sin truncamiento.
     */
    public function up(): void
    {
        Schema::table('ticket_gender_details', function (Blueprint $table) {
            $table->text('reported_person_name')->nullable()->change();
            $table->text('reported_person_details')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_gender_details', function (Blueprint $table) {
            $table->string('reported_person_name')->nullable()->change();
            $table->string('reported_person_details')->nullable()->change();
        });
    }
};
