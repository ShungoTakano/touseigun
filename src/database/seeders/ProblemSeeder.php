<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProblemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //DB::table('problems')->truncate();
        DB::table('problems')->insert([
            [
                'problem_json_file' => 'Sample.json',
                'title' => 'サンプル'
            ],
            [
                'problem_json_file' => 'Problem_1.json',
                'title' => 'バブルソート'
            ],
            [
                'problem_json_file' => 'Problem_2.json',
                'title' => '選択ソート'
            ],
            [
                'problem_json_file' => 'Problem_3.json',
                'title' => '挿入ソート'
            ],
        ]);
    }
}
