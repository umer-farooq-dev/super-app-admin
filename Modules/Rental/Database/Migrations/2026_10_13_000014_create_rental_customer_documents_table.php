<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A customer's driving licence and identity documents for self-driven trips (charges plan step 4).
 * One row per customer and type, reused across trips: a provider confirming a self-driven trip
 * approves them, and that approval carries over until the document expires or is replaced.
 *
 * `trips.customer_document_ids` keeps which documents a trip was booked with, so the provider
 * reviews exactly those.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rental_customer_documents')) {
            Schema::create('rental_customer_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->index();
                // driving_license | national_id | passport
                $table->string('type', 30);
                $table->string('number', 100);
                $table->date('expiry_date');
                // 1–4 files (jpg / png / pdf): [{"name": "...", "type": "image|pdf"}]
                $table->text('images');
                $table->string('storage', 20)->default('public');
                // pending | approved
                $table->string('status', 20)->default('pending');
                // admin | vendor
                $table->string('approved_by', 20)->nullable();
                $table->unsignedBigInteger('approved_by_id')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'type']);
            });
        }

        if (! Schema::hasColumn('trips', 'customer_document_ids')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->json('customer_document_ids')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_customer_documents');

        if (Schema::hasColumn('trips', 'customer_document_ids')) {
            Schema::table('trips', fn (Blueprint $table) => $table->dropColumn('customer_document_ids'));
        }
    }
};
