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
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('auto_welcome_wa')->default(false)->after('is_active');
            $table->text('wa_welcome_template')->nullable()->after('auto_welcome_wa');
        });

        Schema::table('guests', function (Blueprint $table) {
            $table->timestamp('welcome_wa_sent_at')->nullable()->after('wa_sent_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['auto_welcome_wa', 'wa_welcome_template']);
        });

        Schema::table('guests', function (Blueprint $table) {
            $table->dropColumn('welcome_wa_sent_at');
        });
    }
};
