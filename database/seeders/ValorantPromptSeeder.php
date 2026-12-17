<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ValorantPromptSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $today = $now->toDateString();

        $prompts = [
            // Agent berdasarkan Role
            [
                'question_text' => 'Sebutkan Agent Valorant dengan role Duelist! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_role',
                'filter_value'  => 'Duelist',
            ],
            [
                'question_text' => 'Sebutkan Agent Valorant dengan role Controller! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_role',
                'filter_value'  => 'Controller',
            ],
            [
                'question_text' => 'Sebutkan Agent Valorant dengan role Initiator! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_role',
                'filter_value'  => 'Initiator',
            ],
            [
                'question_text' => 'Sebutkan Agent Valorant dengan role Sentinel! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_role',
                'filter_value'  => 'Sentinel',
            ],

            // Agent berdasarkan Map yang pernah dimainkan di VCT
            [
                'question_text' => 'Sebutkan Agent yang pernah di-pick di map Ascent! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_map',
                'filter_value'  => 'Ascent',
            ],
            [
                'question_text' => 'Sebutkan Agent yang pernah di-pick di map Bind! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_map',
                'filter_value'  => 'Bind',
            ],
            [
                'question_text' => 'Sebutkan Agent yang pernah di-pick di map Haven! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_map',
                'filter_value'  => 'Haven',
            ],
            [
                'question_text' => 'Sebutkan Agent yang pernah di-pick di map Lotus! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_map',
                'filter_value'  => 'Lotus',
            ],
            [
                'question_text' => 'Sebutkan Agent yang pernah di-pick di map Abyss! (Turnamen VCT 2021–2026)',
                'filter_type'   => 'valorant_agent_map',
                'filter_value'  => 'Abyss',
            ],

            // Map VCT
            [
                'question_text' => 'Sebutkan map yang pernah dimainkan di panggung turnamen! (VCT 2021–2026)',
                'filter_type'   => 'valorant_map_year',
                'filter_value'  => 'any',
            ],
            [
                'question_text' => 'Sebutkan map yang dimainkan di turnamen VCT tahun 2026! (VCT 2021–2026)',
                'filter_type'   => 'valorant_map_year',
                'filter_value'  => '2026',
            ],
            [
                'question_text' => 'Sebutkan map yang dimainkan di turnamen VCT tahun 2024! (VCT 2021–2026)',
                'filter_type'   => 'valorant_map_year',
                'filter_value'  => '2024',
            ],

            // Tim Esports VCT
            [
                'question_text' => 'Sebutkan tim esports yang pernah tampil di turnamen Valorant Champions! (VCT 2021–2026)',
                'filter_type'   => 'valorant_team_event',
                'filter_value'  => 'champions',
            ],
            [
                'question_text' => 'Sebutkan tim esports yang pernah tampil di turnamen VCT Masters! (VCT 2021–2026)',
                'filter_type'   => 'valorant_team_event',
                'filter_value'  => 'masters',
            ],
            [
                'question_text' => 'Sebutkan tim esports yang bertanding di turnamen VCT 2026! (VCT 2021–2026)',
                'filter_type'   => 'valorant_team_year',
                'filter_value'  => '2026',
            ],
            [
                'question_text' => 'Sebutkan tim esports yang bertanding di turnamen VCT 2025! (VCT 2021–2026)',
                'filter_type'   => 'valorant_team_year',
                'filter_value'  => '2025',
            ],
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
