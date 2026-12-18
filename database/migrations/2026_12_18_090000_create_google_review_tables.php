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
        if (!Schema::hasTable('google_review_locations')) {
            Schema::create('google_review_locations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_unit_id')->nullable()->constrained('business_units')->nullOnDelete();
                $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
                $table->string('name', 150);
                $table->string('city', 100)->nullable();
                $table->string('place_id', 255)->unique();
                $table->string('google_maps_uri', 500)->nullable();
                $table->string('write_review_uri', 500)->nullable();
                $table->text('formatted_address')->nullable();
                $table->decimal('rating', 3, 2)->nullable();
                $table->unsignedInteger('user_rating_count')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamp('last_synced_at')->nullable();
                $table->string('last_sync_status', 30)->nullable();
                $table->text('last_sync_error')->nullable();
                $table->timestamps();

                $table->index(['is_active', 'business_unit_id', 'sort_order'], 'idx_grl_active_bu_sort');
            });
        }

        if (!Schema::hasTable('google_reviews')) {
            Schema::create('google_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('google_review_location_id')->constrained('google_review_locations')->cascadeOnDelete();
                $table->string('google_review_id', 255);
                $table->string('author_name', 150);
                $table->string('author_uri', 500)->nullable();
                $table->string('author_photo_uri', 500)->nullable();
                $table->unsignedTinyInteger('rating');
                $table->text('text')->nullable();
                $table->text('original_text')->nullable();
                $table->string('language_code', 16)->nullable();
                $table->string('relative_publish_time_description', 100)->nullable();
                $table->timestamp('published_at')->nullable();
                $table->string('google_maps_uri', 500)->nullable();
                $table->boolean('is_visible')->default(true);
                $table->boolean('is_featured')->default(false);
                $table->json('raw_payload')->nullable();
                $table->timestamps();

                $table->unique(['google_review_location_id', 'google_review_id'], 'uniq_gr_location_review');
                $table->index(['google_review_location_id', 'is_visible', 'rating'], 'idx_gr_loc_vis_rating');
                $table->index(['is_visible', 'is_featured', 'published_at'], 'idx_gr_vis_feat_pub');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('google_reviews');
        Schema::dropIfExists('google_review_locations');
    }
};
