<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Tayon launch (Apps → Image Converter): link users to their Tayon login and mark automatic connections. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('tayon_account_uid', 40)->nullable()->unique()->after('email');
            $table->string('created_via', 16)->default('password')->after('tayon_account_uid'); // password | tayon
        });
        Schema::table('tayon_connections', function (Blueprint $table) {
            $table->string('source', 16)->default('manual')->after('user_id'); // manual | tayon_launch
            $table->string('tayon_account_uid', 40)->nullable()->index()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('tayon_connections', function (Blueprint $table) {
            $table->dropIndex(['tayon_account_uid']);
            $table->dropColumn(['source', 'tayon_account_uid']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['tayon_account_uid']);
            $table->dropColumn(['tayon_account_uid', 'created_via']);
        });
    }
};
