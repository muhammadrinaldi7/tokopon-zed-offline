<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('google_reviews')) {
            return;
        }

        if (Schema::hasColumn('google_reviews', 'google_review_location_id')) {
            if (DB::getDriverName() !== 'sqlite') {
                try {
                    Schema::table('google_reviews', function (Blueprint $table) {
                        $table->dropForeign(['google_review_location_id']);
                    });
                } catch (\Throwable $e) {
                    // Foreign key mungkin sudah tidak ada
                }

                Schema::table('google_reviews', function (Blueprint $table) {
                    $table->unsignedBigInteger('google_review_location_id')->nullable()->change();
                });

                try {
                    Schema::table('google_reviews', function (Blueprint $table) {
                        $table->foreign('google_review_location_id')
                            ->references('id')
                            ->on('google_review_locations')
                            ->nullOnDelete();
                    });
                } catch (\Throwable $e) {
                    // Abaikan jika foreign key sudah ada
                }
            } else {
                Schema::table('google_reviews', function (Blueprint $table) {
                    $table->unsignedBigInteger('google_review_location_id')->nullable()->change();
                });
            }
        }

        Schema::table('google_reviews', function (Blueprint $table) {
            if (!Schema::hasColumn('google_reviews', 'business_unit_id')) {
                $table->unsignedBigInteger('business_unit_id')->nullable()->index();
            }
            if (!Schema::hasColumn('google_reviews', 'source')) {
                $table->string('source', 32)->default('google')->index();
            }
            if (!Schema::hasColumn('google_reviews', 'product_name')) {
                $table->string('product_name', 180)->nullable();
            }
            if (!Schema::hasColumn('google_reviews', 'photos')) {
                $table->json('photos')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('google_reviews')) {
            return;
        }

        Schema::table('google_reviews', function (Blueprint $table) {
            $drop = [];
            foreach (['business_unit_id', 'source', 'product_name', 'photos'] as $col) {
                if (Schema::hasColumn('google_reviews', $col)) {
                    $drop[] = $col;
                }
            }
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
