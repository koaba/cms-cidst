<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('pdf_status', 16)->nullable()->index()->after('variants');
            $table->boolean('pdf_watermark')->default(false)->after('pdf_status');
            $table->timestamp('pdf_status_at')->nullable()->after('pdf_watermark');
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropIndex(['pdf_status']);
            $table->dropColumn(['pdf_status', 'pdf_watermark', 'pdf_status_at']);
        });
    }
};
