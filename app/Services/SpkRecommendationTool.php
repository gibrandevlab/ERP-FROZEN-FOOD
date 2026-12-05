<?php

namespace App\Services;

use JsonException;

class SpkRecommendationTool
{
    public static function getToolDefinition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'get_restock_recommendations',
                'description' => 'Mengambil rekomendasi restock yang dihitung oleh SpkService yang sama dengan halaman /spk. Wajib gunakan tool ini untuk pertanyaan rekomendasi restock, urutan prioritas restock, atau jumlah yang perlu dibeli. Default target 30 hari; gunakan target_days jika pengguna menyebut horizon lain.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'target_days' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'maximum' => 365,
                            'description' => 'Target cakupan stok yang diinginkan. Default 30 hari.',
                        ],
                    ],
                    'required' => [],
                ],
            ],
        ];
    }

    /**
     * @throws JsonException
     */
    public static function execute(array $arguments): string
    {
        $targetDays = $arguments['target_days'] ?? 30;
        $validatedTargetDays = filter_var($targetDays, FILTER_VALIDATE_INT);

        if ($validatedTargetDays === false || $validatedTargetDays < 1 || $validatedTargetDays > 365) {
            return json_encode([
                'status' => 'error',
                'message' => 'target_days harus berupa bilangan bulat antara 1 dan 365.',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        $spkData = (new SpkService())->run($validatedTargetDays);
        $recommendations = array_values(array_filter(
            $spkData['results'],
            fn (array $result): bool => $result['recommended_buy'] > 0
        ));
        $topRecommendations = array_slice($recommendations, 0, 20);

        return json_encode([
            'status' => 'success',
            'method' => 'Entropy + SAW (SpkService)',
            'sales_history_days' => 30,
            'target_days' => $validatedTargetDays,
            'total_products_analyzed' => $spkData['total_products'],
            'products_requiring_restock' => count($recommendations),
            'weights' => $spkData['weights'],
            'recommendations' => array_map(
                fn (array $result): array => [
                    'rank' => $result['rank'],
                    'name' => $result['name'],
                    'sku' => $result['sku'],
                    'unit' => $result['unit'],
                    'priority' => $result['priority'],
                    'score' => $result['score'],
                    'current_stock' => $result['c1_stok'],
                    'sold_last_30_days' => $result['c2_terjual'],
                    'stock_turnover' => $result['c3_perputaran'],
                    'lead_time_days' => $result['c4_lead_time'],
                    'daily_sales_rate' => $result['daily_rate'],
                    'target_stock' => $result['target_stock'],
                    'recommended_buy' => $result['recommended_buy'],
                    'stock_days_remaining' => $result['sisa_hari'],
                ],
                $topRecommendations
            ),
            'results_truncated' => count($recommendations) > count($topRecommendations),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
