<?php
function loadRouters(): array
{
    $file = __DIR__ . '/routers.json';
    if (!file_exists($file)) return [];
    return json_decode(file_get_contents($file), true) ?? [];
}
function saveRouters(array $r): void
{
    file_put_contents(__DIR__ . '/routers.json', json_encode($r, JSON_PRETTY_PRINT));
}
function getRouterById(string $id): ?array
{
    foreach (loadRouters() as $r) if ($r['id'] === $id) return $r;
    return null;
}
function connectRouter(array $cfg)
{
    require_once __DIR__ . '/routeros_api.class.php';
    $API = new RouterosAPI();
    $API->debug   = false;
    $API->port    = $cfg['port'];
    $API->timeout = $cfg['timeout'] ?? 3;
    if ($API->connect($cfg['host'], $cfg['user'], $cfg['pass'])) return $API;
    throw new Exception('Gagal konek ke RouterOS (' . $cfg['host'] . ')');
}
function loadBillingData(): array
{
    $file = __DIR__ . '/billing_data.json';
    if (!file_exists($file)) return [];
    return json_decode(file_get_contents($file), true) ?? [];
}

function saveBillingData(array $data): void
{
    // Mengurutkan data berdasarkan kunci (nama user) sebelum menyimpan
    ksort($data);
    file_put_contents(__DIR__ . '/billing_data.json', json_encode($data, JSON_PRETTY_PRINT));
}
function loadSales(): array
{
    $file = __DIR__ . '/sales.json';
    if (!file_exists($file)) return [];
    return json_decode(file_get_contents($file), true) ?? [];
}

function saveSales(array $sales): void
{
    sort($sales); // Selalu urutkan sales berdasarkan abjad
    file_put_contents(__DIR__ . '/sales.json', json_encode(array_values($sales), JSON_PRETTY_PRINT));
}
?>