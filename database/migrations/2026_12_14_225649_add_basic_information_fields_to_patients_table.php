<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->string('first_name', 100)->nullable()->after('patient_number');
            $table->string('middle_name', 100)->nullable()->after('first_name');
            $table->string('last_name', 100)->nullable()->after('middle_name');
            $table->string('nationality', 100)->nullable()->after('civil_status');
            $table->string('religion', 100)->nullable()->after('nationality');
            $table->string('person_type', 50)->nullable()->after('religion');
            $table->string('designation_year_level', 100)->nullable()->after('person_type');
            $table->string('campus', 150)->nullable()->after('designation_year_level');
            $table->string('department', 150)->nullable()->after('campus');
            $table->unsignedTinyInteger('brothers_count')->nullable()->after('department');
            $table->unsignedTinyInteger('sisters_count')->nullable()->after('brothers_count');
            $table->string('last_school_attended', 200)->nullable()->after('sisters_count');
            $table->string('last_school_address', 255)->nullable()->after('last_school_attended');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn([
                'first_name',
                'middle_name',
                'last_name',
                'nationality',
                'religion',
                'person_type',
                'designation_year_level',
                'campus',
                'department',
                'brothers_count',
                'sisters_count',
                'last_school_attended',
                'last_school_address',
            ]);
        });
    }
};
