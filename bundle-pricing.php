<?php
declare(strict_types=1);

/**
 * Portfolio adaptation of the cart bundle planner used at INEX Cosmetics.
 * The WooCommerce adapter passes validated groups of cart rows (minor units).
 * This example uses synthetic cart keys and prices; it contains no live data,
 * configuration, payment credentials, or customer information.
 */
final class BundlePricing
{
    /** @param array<string, array<int, array{key:string, qty:int, cents:int}>> $groups */
    public static function plan(array $groups, int $bundlePriceCents): array
    {
        if ($bundlePriceCents <= 0) {
            throw new InvalidArgumentException('Bundle price must be positive.');
        }
        $out = ['count' => 0, 'discount_cents' => 0, 'keys' => []];
        $groups = [
            'elixirs' => array_values($groups['elixirs'] ?? []),
            'creams' => array_values($groups['creams'] ?? []),
        ];
        foreach ($groups as &$rows) {
            $rows = array_values(array_filter($rows, static fn($row) =>
                $row['qty'] > 0 && $row['cents'] > 0));
            // Highest saving first, with deterministic tie-breaking.
            usort($rows, static fn($a, $b) =>
                ($b['cents'] <=> $a['cents']) ?: strcmp($a['key'], $b['key']));
        }
        unset($rows);
        $i = 0;
        $j = 0;
        while (isset($groups['elixirs'][$i], $groups['creams'][$j])) {
            $elixir = &$groups['elixirs'][$i];
            $cream = &$groups['creams'][$j];
            $qty = min($elixir['qty'], $cream['qty']);
            $saving = $elixir['cents'] + $cream['cents'] - $bundlePriceCents;
            // Do not increase the price of an already cheaper combination.
            if ($saving <= 0) {
                break;
            }
            $out['count'] += $qty;
            $out['discount_cents'] += $qty * $saving;
            $out['keys'][$elixir['key']] = true;
            $out['keys'][$cream['key']] = true;
            $elixir['qty'] -= $qty;
            $cream['qty'] -= $qty;
            if (!$elixir['qty']) {
                ++$i;
            }
            if (!$cream['qty']) {
                ++$j;
            }
            unset($elixir, $cream);
        }
        return $out;
    }
}

// Standalone regression cases, no WordPress or database required.
// Run: php bundle-pricing.php
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $row = static fn(string $key, int $qty, int $cents): array =>
        ['key' => $key, 'qty' => $qty, 'cents' => $cents];
    $check = static function(string $name, bool $condition): void {
        if (!$condition) {
            throw new RuntimeException("Failed: {$name}");
        }
        echo "PASS: {$name}\n";
    };
    $price = 8000;
    $groups = [
        'elixirs' => [$row('e', 2, 5000)],
        'creams' => [$row('c-low', 1, 3500), $row('c-high', 2, 6000)],
    ];
    $result = BundlePricing::plan($groups, $price);
    $check('highest saving first; two pairs', $result['count'] === 2
        && $result['discount_cents'] === 6000
        && !isset($result['keys']['c-low']));
    $check('repeat calculation is stable', BundlePricing::plan($groups, $price) === $result);
    $check('missing partner', BundlePricing::plan(['elixirs' => [$row('e', 2, 5000)]], $price)['count'] === 0);
    $check('no discount on a cheaper combination', BundlePricing::plan([
        'elixirs' => [$row('e', 1, 3000)], 'creams' => [$row('c', 1, 4000)]
    ], $price)['discount_cents'] === 0);
    $check('one pair with excess units', BundlePricing::plan([
        'elixirs' => [$row('e', 5, 5000)], 'creams' => [$row('c', 1, 4000)]
    ], $price)['discount_cents'] === 1000);
    $check('zero quantity excluded', BundlePricing::plan([
        'elixirs' => [$row('e', 0, 5000)], 'creams' => [$row('c', 1, 6000)]
    ], $price)['count'] === 0);
}
