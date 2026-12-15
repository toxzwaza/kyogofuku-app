<?php

namespace App\Support;

use App\Models\Event;

/**
 * イベントごとの LP の出し分け（予約ボタンの文言・画像を押したときの動き）。
 * 正本は config/lp_event_overrides.php。書いていないイベントは null を返す（今までどおり）。
 */
class LpEventOverrides
{
    private const MAPS_SEARCH_URL = 'https://www.google.com/maps/search/?api=1&query=';

    /**
     * Vue に渡す値（lpOverrides）。出し分けのないイベントは null
     *
     * @param  iterable<int, mixed>  $venues  公開ページに出す会場（id・name・address を持つ配列かモデル）
     * @return array<string, mixed>|null
     */
    public static function propsForEvent(Event $event, iterable $venues = []): ?array
    {
        $conf = config('lp_event_overrides.events.'.$event->id);
        if (!is_array($conf) || $conf === []) {
            return null;
        }

        $venueById = [];
        foreach ($venues as $venue) {
            $id = data_get($venue, 'id');
            if ($id !== null) {
                $venueById[(int) $id] = $venue;
            }
        }

        $images = [];
        foreach ((array) ($conf['images'] ?? []) as $imageId => $action) {
            $built = self::buildImageAction((array) $action, $venueById);
            if ($built !== null) {
                $images[(string) $imageId] = $built;
            }
        }

        return [
            'ctaInlineLabel' => self::label($conf['cta_inline_label'] ?? null),
            'ctaFixedLabel' => self::label($conf['cta_fixed_label'] ?? null),
            'imageActions' => (object) $images,
        ];
    }

    /**
     * @param  array<string, mixed>  $action
     * @param  array<int, mixed>  $venueById
     * @return array<string, mixed>|null
     */
    private static function buildImageAction(array $action, array $venueById): ?array
    {
        switch ($action['action'] ?? null) {
            case 'reserve':
                return ['type' => 'reserve'];

            case 'map_areas':
                $areas = [];
                foreach ((array) ($action['areas'] ?? []) as $area) {
                    $venue = $venueById[(int) ($area['venue_id'] ?? 0)] ?? null;
                    if ($venue === null) {
                        continue; // このイベントに付いていない会場は出さない
                    }
                    // 住所だけだと同じ住所の別の店（例：城東店→「ソフトバンク城東」）が出るので、会場名＋住所で探す
                    $address = trim((string) data_get($venue, 'address', ''));
                    if ($address === '' && !isset($area['query'])) {
                        continue;
                    }
                    $query = trim((string) ($area['query'] ?? (data_get($venue, 'name', '').' '.$address)));
                    $areas[] = [
                        'left' => (float) ($area['left'] ?? 0),
                        'top' => (float) ($area['top'] ?? 0),
                        'width' => (float) ($area['width'] ?? 0),
                        'height' => (float) ($area['height'] ?? 0),
                        'url' => self::MAPS_SEARCH_URL.rawurlencode($query),
                        'label' => (string) ($area['label'] ?? data_get($venue, 'name', '会場')).'の地図を開く',
                    ];
                }

                return $areas === [] ? null : ['type' => 'map_areas', 'areas' => $areas];

            default:
                return null;
        }
    }

    private static function label(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
