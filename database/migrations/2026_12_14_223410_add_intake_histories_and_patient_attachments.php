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
            $table->json('medical_history_intake')->nullable()->after('photo_path');
            $table->json('family_history_intake')->nullable()->after('medical_history_intake');
            $table->json('personal_social_history')->nullable()->after('family_history_intake');
        });

        Schema::create('patient_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150)->nullable();
            $table->string('original_name');
            $table->string('file_path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_attachments');

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn([
                'medical_history_intake',
                'family_history_intake',
                'personal_social_history',
            ]);
        });
    }
};
