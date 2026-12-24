<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBlockTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
      Schema::create('block', function (Blueprint $table) {
        $table->increments('id');
        $table->string('description');
        $table->string('alternative_description')->default('');
        $table->boolean('isDance');
        $table->string('type')->nullable();
        $table->string('dance')->nullable();
        $table->boolean('closed')->nullable();
        $table->string('groups')->default('1');
        $table->string('floor', 2)->default('AB');
        $table->unsignedInteger('executionGroup')->nullable();
        $table->unsignedInteger('executionSlot')->default(1);
        $table->unsignedInteger('presentationId')->nullable();
        $table->unsignedInteger('danceOrder')->nullable();
      });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('block');
    }
}
