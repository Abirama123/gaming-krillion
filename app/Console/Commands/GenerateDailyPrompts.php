<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateDailyPrompts extends Command
{
    protected $signature = 'prompts:generate {--count=45 : Jumlah soal yang dibuat} {--fresh : Hapus semua soal lama sebelum generate}';
    protected $description = 'Generate bank soal variatif & populer (Steam + RAWG metadata)';

    public function handle(): void
    {
        if ($this->option('fresh')) {
            DB::table('prompts')->delete();
            $this->warn('Bank soal lama telah dibersihkan.');
        }

        $count = (int) $this->option('count');
        $today = now()->toDateString();
        $now = now();

        $blacklistTags = [
            'Singleplayer', 'Single-player', 'Multi-player', 'Multiplayer', 'Action',
            'Adventure', 'Indie', 'Casual', 'RPG', 'Simulation', 'Strategy',
            'Steam Achievements', 'Steam Cloud', 'Steam Trading Cards', 'Steam Leaderboards',
            'Full controller support', 'Partial Controller Support', 'Family Sharing',
            'Remote Play on Phone', 'Remote Play on Tablet', 'Remote Play on TV',
            'Remote Play Together', 'Stats', 'Captions available', 'Commentary available',
            'Includes level editor', 'VR Supported', 'In-App Purchases', 'Online PvP',
            'Online Co-op', 'Online Co-Op', 'Co-op', 'PvP', 'PvE', '2D', '3D',
            'Atmospheric', 'Great Soundtrack', 'Replay Value', 'Free to Play', 'Free To Play',
            'Early Access', 'Colorful', 'Cute', 'Funny', 'Difficult', 'Violent', 'Gore',
            'Sexual Content', 'Nudity', 'NSFW', 'Mature', 'Blood', 'Soundtrack', 'Short',
            'First-Person', 'Third Person', 'Third-Person Shooter', 'Story Rich',
        ];

        $pool = [];

        // 1. Tag spesifik populer
        $tags = DB::table('game_tag')
            ->join('tags', 'tags.id', '=', 'game_tag.tag_id')
            ->select('tags.name', DB::raw('COUNT(*) as total'))
            ->whereNotIn('tags.name', $blacklistTags)
            ->groupBy('tags.name')
            ->having('total', '>=', 80)
            ->inRandomOrder()
            ->limit(15)
            ->get();

        foreach ($tags as $tag) {
            $pool[] = [
                'question_text' => "Sebutkan game dengan tag \"{$tag->name}\"!",
                'filter_type'   => 'tag',
                'filter_value'  => $tag->name,
            ];
        }

        // 2. Tahun rilis pasti
        $years = DB::table('games')
            ->select('release_year', DB::raw('COUNT(*) as total'))
            ->whereBetween('release_year', [2007, 2025])
            ->groupBy('release_year')
            ->having('total', '>=', 80)
            ->inRandomOrder()
            ->limit(5)
            ->get();

        foreach ($years as $y) {
            $pool[] = [
                'question_text' => "Sebutkan game yang dirilis tepat pada tahun {$y->release_year}!",
                'filter_type'   => 'year_exact',
                'filter_value'  => (string) $y->release_year,
            ];
        }

        // 3. Era rilis
        $pool[] = ['question_text' => 'Sebutkan game yang dirilis sebelum tahun 2005!', 'filter_type' => 'year_before', 'filter_value' => '2005'];
        $pool[] = ['question_text' => 'Sebutkan game yang dirilis sebelum tahun 2010!', 'filter_type' => 'year_before', 'filter_value' => '2010'];
        $pool[] = ['question_text' => 'Sebutkan game yang dirilis setelah tahun 2022!', 'filter_type' => 'year_after', 'filter_value' => '2022'];

        // 4. Skor Metacritic
        foreach ([85, 88, 90, 92] as $score) {
            $pool[] = [
                'question_text' => "Sebutkan game dengan skor Metacritic minimal {$score}!",
                'filter_type'   => 'metacritic_min',
                'filter_value'  => (string) $score,
            ];
        }

        // 5. Developer & Publisher TERKENAL (Whitelist kurasi — anti niche)
        $famousDevs = [
            'FromSoftware', 'Valve', 'Capcom', 'CAPCOM Co., Ltd.', 'Naughty Dog', 'Rockstar North',
            'CD PROJEKT RED', 'Bethesda Game Studios', 'Nintendo', 'Kojima Productions',
            'Square Enix', 'BioWare', 'Insomniac Games', 'Santa Monica Studio',
            'Respawn Entertainment', 'Larian Studios', 'Atlus', 'Ryu Ga Gotoku Studio',
            'Toby Fox', 'Team Cherry', 'Supergiant Games', 'Remedy Entertainment',
            'Arkane Studios', 'Bungie', 'Blizzard Entertainment', 'Ubisoft Montreal',
        ];

        $famousPubs = [
            'Nintendo', 'Sony Interactive Entertainment', 'PlayStation Publishing',
            'Capcom', 'CAPCOM Co., Ltd.', 'Square Enix', 'Ubisoft', 'Electronic Arts',
            'Bandai Namco', 'BANDAI NAMCO Entertainment', 'SEGA', 'Konami',
            'Bethesda Softworks', 'Rockstar Games', 'Activision', 'Valve',
            'Warner Bros. Games', '2K', 'Devolver Digital', 'Atlus',
            'Take-Two Interactive', 'Xbox Game Studios', 'CD PROJEKT RED',
            'Focus Entertainment', 'Koei Tecmo', 'THQ Nordic', 'Paradox Interactive',
        ];

        $devs = DB::table('games')
            ->select('developers', DB::raw('COUNT(*) as total'))
            ->whereIn('developers', $famousDevs)
            ->groupBy('developers')
            ->having('total', '>=', 2)
            ->inRandomOrder()
            ->limit(5)
            ->get();

        foreach ($devs as $dev) {
            $pool[] = [
                'question_text' => "Sebutkan game buatan developer {$dev->developers}!",
                'filter_type'   => 'developer',
                'filter_value'  => $dev->developers,
            ];
        }

        $pubs = DB::table('games')
            ->select('publishers', DB::raw('COUNT(*) as total'))
            ->whereIn('publishers', $famousPubs)
            ->groupBy('publishers')
            ->having('total', '>=', 3)
            ->inRandomOrder()
            ->limit(5)
            ->get();

        foreach ($pubs as $pub) {
            $pool[] = [
                'question_text' => "Sebutkan game yang diterbitkan (publisher) oleh {$pub->publishers}!",
                'filter_type'   => 'publisher',
                'filter_value'  => $pub->publishers,
            ];
        }

        // 6. Platform (RAWG)
        $platforms = ['Nintendo Switch', 'PlayStation 2', 'PlayStation 4', 'PlayStation 5', 'Xbox 360', 'macOS', 'Linux'];
        foreach ($platforms as $platform) {
            $pool[] = [
                'question_text' => "Sebutkan game yang tersedia di platform {$platform}!",
                'filter_type'   => 'platform',
                'filter_value'  => $platform,
            ];
        }

        // 7. Durasi tamat / Playtime
        $pool[] = ['question_text' => 'Sebutkan game dengan waktu main di atas 10 jam!', 'filter_type' => 'playtime_min', 'filter_value' => '10'];
        $pool[] = ['question_text' => 'Sebutkan game dengan waktu main di atas 15 jam!', 'filter_type' => 'playtime_min', 'filter_value' => '15'];
        $pool[] = ['question_text' => 'Sebutkan game dengan waktu main di atas 20 jam!', 'filter_type' => 'playtime_min', 'filter_value' => '20'];

        // 8. Rating usia / ESRB (RAWG)
        $esrbs = [
            'Mature'       => 'Mature (17+)',
            'Teen'         => 'Teen (13+)',
            'Everyone'     => 'Everyone (E)',
            'Everyone 10+' => 'Everyone 10+ (E10+)',
        ];
        foreach ($esrbs as $val => $label) {
            $pool[] = [
                'question_text' => "Sebutkan game dengan rating usia ESRB {$label}!",
                'filter_type'   => 'esrb',
                'filter_value'  => $val,
            ];
        }

        // 9. Toko / Distribusi (RAWG)
        foreach (['GOG', 'Epic Games', 'PlayStation Store', 'Nintendo Store'] as $store) {
            $pool[] = [
                'question_text' => "Sebutkan game yang dijual di {$store}!",
                'filter_type'   => 'store',
                'filter_value'  => $store,
            ];
        }

        // Hindari duplikat dengan soal yang sudah ada
        $existingKeys = DB::table('prompts')
            ->get(['filter_type', 'filter_value'])
            ->map(fn ($p) => $p->filter_type . '|' . strtolower($p->filter_value))
            ->flip()
            ->toArray();

        $uniquePool = array_filter($pool, function ($item) use ($existingKeys) {
            $key = $item['filter_type'] . '|' . strtolower($item['filter_value']);
            return !isset($existingKeys[$key]);
        });

        shuffle($uniquePool);
        $selected = array_slice($uniquePool, 0, $count);

        foreach ($selected as $i => $item) {
            DB::table('prompts')->insert([
                'question_text' => $item['question_text'],
                'filter_type'   => $item['filter_type'],
                'filter_value'  => $item['filter_value'],
                'active_date'   => $today,
                'prompt_order'  => $i + 1,
                'is_active'     => true,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }

        $this->info(count($selected) . ' soal variatif & populer (tanpa rating RAWG) berhasil dibuat!');
    }
}
