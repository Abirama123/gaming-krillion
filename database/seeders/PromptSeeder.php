<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PromptSeeder extends Seeder
{
    public function run(): void
    {
        $today = now()->toDateString();
        $now = now();

        $prompts = [
            [
                'question_text' => 'Sebutkan game dengan tag Soulslike / Souls-like!',
                'filter_type'   => 'tag',
                'filter_value'  => 'Souls-like',
                'active_date'   => $today,
                'prompt_order'  => 1,
                'is_active'     => true,
            ],
            [
                'question_text' => 'Sebutkan game yang dirilis sebelum tahun 2005!',
                'filter_type'   => 'year_before',
                'filter_value'  => '2005',
                'active_date'   => $today,
                'prompt_order'  => 2,
                'is_active'     => true,
            ],
            [
                'question_text' => 'Sebutkan game dengan skor Metacritic minimal 90!',
                'filter_type'   => 'metacritic_min',
                'filter_value'  => '90',
                'active_date'   => $today,
                'prompt_order'  => 3,
                'is_active'     => true,
            ],
            [
                'question_text' => 'Sebutkan game buatan developer Capcom!',
                'filter_type'   => 'developer',
                'filter_value'  => 'Capcom',
                'active_date'   => $today,
                'prompt_order'  => 4,
                'is_active'     => true,
            ],
            [
                'question_text' => 'Sebutkan game dengan tag Roguelike Deckbuilder!',
                'filter_type'   => 'tag',
                'filter_value'  => 'Roguelike Deckbuilder',
                'active_date'   => $today,
                'prompt_order'  => 5,
                'is_active'     => true,
            ],
            [
                'question_text' => 'Sebutkan game yang diterbitkan (publisher) oleh Devolver Digital!',
                'filter_type'   => 'publisher',
                'filter_value'  => 'Devolver Digital',
                'active_date'   => $today,
                'prompt_order'  => 6,
                'is_active'     => true,
            ],
            [
                'question_text' => 'Sebutkan game yang dirilis tepat pada tahun 2018!',
                'filter_type'   => 'year_exact',
                'filter_value'  => '2018',
                'active_date'   => $today,
                'prompt_order'  => 7,
                'is_active'     => true,
            ],
        ];

        foreach ($prompts as &$prompt) {
            $prompt['created_at'] = $now;
            $prompt['updated_at'] = $now;
        }

        DB::table('prompts')->insert($prompts);
    }
}
