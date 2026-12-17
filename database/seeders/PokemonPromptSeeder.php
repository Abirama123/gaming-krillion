<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PokemonPromptSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $today = $now->toDateString();

        $prompts = [
            // Single Type
            ['question_text' => 'Sebutkan Pokémon tipe Fire!', 'filter_type' => 'pokemon_type', 'filter_value' => 'Fire'],
            ['question_text' => 'Sebutkan Pokémon tipe Water!', 'filter_type' => 'pokemon_type', 'filter_value' => 'Water'],
            ['question_text' => 'Sebutkan Pokémon tipe Grass!', 'filter_type' => 'pokemon_type', 'filter_value' => 'Grass'],
            ['question_text' => 'Sebutkan Pokémon tipe Electric!', 'filter_type' => 'pokemon_type', 'filter_value' => 'Electric'],
            ['question_text' => 'Sebutkan Pokémon tipe Dragon!', 'filter_type' => 'pokemon_type', 'filter_value' => 'Dragon'],
            ['question_text' => 'Sebutkan Pokémon tipe Psychic!', 'filter_type' => 'pokemon_type', 'filter_value' => 'Psychic'],
            ['question_text' => 'Sebutkan Pokémon tipe Ghost!', 'filter_type' => 'pokemon_type', 'filter_value' => 'Ghost'],
            ['question_text' => 'Sebutkan Pokémon tipe Steel!', 'filter_type' => 'pokemon_type', 'filter_value' => 'Steel'],

            // Dual Type (terverifikasi banyak jawaban valid di Pokemon.csv)
            ['question_text' => 'Sebutkan Pokémon dual-type Grass & Poison!', 'filter_type' => 'pokemon_dual_type', 'filter_value' => 'Grass,Poison'],
            ['question_text' => 'Sebutkan Pokémon dual-type Water & Ground!', 'filter_type' => 'pokemon_dual_type', 'filter_value' => 'Water,Ground'],
            ['question_text' => 'Sebutkan Pokémon dual-type Fire & Fighting!', 'filter_type' => 'pokemon_dual_type', 'filter_value' => 'Fire,Fighting'],
            ['question_text' => 'Sebutkan Pokémon dual-type Bug & Flying!', 'filter_type' => 'pokemon_dual_type', 'filter_value' => 'Bug,Flying'],
            ['question_text' => 'Sebutkan Pokémon dual-type Dragon & Flying!', 'filter_type' => 'pokemon_dual_type', 'filter_value' => 'Dragon,Flying'],
            ['question_text' => 'Sebutkan Pokémon dual-type Normal & Flying!', 'filter_type' => 'pokemon_dual_type', 'filter_value' => 'Normal,Flying'],
            ['question_text' => 'Sebutkan Pokémon dual-type Rock & Water!', 'filter_type' => 'pokemon_dual_type', 'filter_value' => 'Rock,Water'],

            // Generasi (Gen 1 - 6)
            ['question_text' => 'Sebutkan Pokémon dari Generasi 1 (Kanto)!', 'filter_type' => 'pokemon_gen', 'filter_value' => '1'],
            ['question_text' => 'Sebutkan Pokémon dari Generasi 2 (Johto)!', 'filter_type' => 'pokemon_gen', 'filter_value' => '2'],
            ['question_text' => 'Sebutkan Pokémon dari Generasi 3 (Hoenn)!', 'filter_type' => 'pokemon_gen', 'filter_value' => '3'],
            ['question_text' => 'Sebutkan Pokémon dari Generasi 4 (Sinnoh)!', 'filter_type' => 'pokemon_gen', 'filter_value' => '4'],
            ['question_text' => 'Sebutkan Pokémon dari Generasi 5 (Unova)!', 'filter_type' => 'pokemon_gen', 'filter_value' => '5'],
            ['question_text' => 'Sebutkan Pokémon dari Generasi 6 (Kalos)!', 'filter_type' => 'pokemon_gen', 'filter_value' => '6'],

            // Spesial
            ['question_text' => 'Sebutkan Pokémon Legendary (Gen 1–6)!', 'filter_type' => 'pokemon_legendary', 'filter_value' => 'true'],
            ['question_text' => 'Sebutkan Pokémon yang punya form Mega Evolution!', 'filter_type' => 'pokemon_mega', 'filter_value' => 'true'],
        ];

        foreach ($prompts as $index => $p) {
            DB::table('prompts')->updateOrInsert(
                [
                    'filter_type'  => $p['filter_type'],
                    'filter_value' => $p['filter_value'],
                ],
                [
                    'question_text' => $p['question_text'],
                    'prompt_order'  => $index + 1,
                    'active_date'   => $today,
                    'is_active'     => true,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]
            );
        }
    }
}
