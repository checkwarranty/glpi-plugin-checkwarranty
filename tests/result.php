<?php
define('GLPI_ROOT', __DIR__);
if (!defined('PLUGIN_CHECKWARRANTY_VERSION')) {
    define('PLUGIN_CHECKWARRANTY_VERSION', '1.0.1');
}
require dirname(__DIR__) . '/inc/result.class.php';
require dirname(__DIR__) . '/inc/api.class.php';

function expect($actual, $expected, string $message): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
}

$result = PluginCheckwarrantyResult::normalize([
    'status' => 'completed',
    'warranty' => ['status' => 'unknown', 'endDate' => '2027-01-05', 'details' => ['processor' => 'Xeon']],
]);
expect($result['specs']['cpu'], 'Xeon', 'Specs-only public DTO');
$payload = PluginCheckwarrantyResult::infocomPayload($result, ['warranty_info' => 'Manual note']);
expect(isset($payload['buy_date']), false, 'Purchase date preserved');
expect(isset($payload['warranty_date']), false, 'Dell start remains unknown');
expect(str_contains($payload['warranty_info'], 'expiry=2027-01-05'), true, 'Exact expiry retained');
expect(str_contains($payload['warranty_info'], 'Manual note'), true, 'Manual notes retained');
expect(PluginCheckwarrantyResult::normalize(['status' => 'failed']), null, 'Errors rejected');
expect(PluginCheckwarrantyResult::normalize(['status' => 'completed', 'warranty' => ['status' => 'not_found']]), null, 'Not found rejected');
expect(PluginCheckwarrantyResult::date('2026-02-31'), null, 'Invalid date rejected');
$exact = PluginCheckwarrantyResult::normalize(['status' => 'completed', 'warranty' => ['startDate' => '2024-01-01', 'endDate' => '2027-01-01']]);
$payload = PluginCheckwarrantyResult::infocomPayload($exact, []);
expect($payload['warranty_date'], '2024-01-01', 'Native warranty commencement');
expect($payload['warranty_duration'], 36, 'Exact calendar duration');
$exact['warranty']['startDateSource'] = 'estimated';
expect(isset(PluginCheckwarrantyResult::infocomPayload($exact, [])['warranty_date']), false, 'Estimated start excluded');
$partial = PluginCheckwarrantyResult::normalize(['status' => 'completed', 'warranty' => ['status' => 'unknown', 'details' => ['processor' => 'Xeon']]]);
$merged = PluginCheckwarrantyResult::merge($partial, $result);
expect($merged['warranty']['endDate'], '2027-01-05', 'Partial refresh retains verified expiry');
$payload = PluginCheckwarrantyResult::infocomPayload($partial, ['warranty_info' => 'Manual note' . "\n" . '[CheckWarranty] expiry=2027-01-05; SLA=ProSupport']);
expect(str_contains($payload['warranty_info'], 'expiry=2027-01-05'), true, 'Prior notes retain expiry');
expect(str_contains($payload['warranty_info'], 'SLA=ProSupport'), true, 'Prior notes retain SLA');
$candidates = PluginCheckwarrantyResult::normalizeCandidateProducts([
    ['productNumber' => 'P16927-S01', 'productName' => 'HPE ML30 Gen10'],
    ['productNumber' => 'p16927-s01', 'productName' => 'Duplicate ignored'],
    ['productNumber' => '639829-005', 'productName' => 'HP DL380G7'],
]);
expect(count($candidates), 2, 'Candidate products normalized and deduplicated');
expect($candidates[0]['productNumber'], 'P16927-S01', 'First candidate retained');
expect(PluginCheckwarrantyApi::detectBrand('2M2952039S', 'ProLiant ML30 Gen10', 'Hewlett Packard Enterprise'), 'hpe', 'HPE manufacturer + ProLiant');
expect(PluginCheckwarrantyApi::detectBrand('2M2952039S'), 'hpe', 'HPE 2M2 prefix');
expect(PluginCheckwarrantyApi::detectBrand('5CG1234567', 'EliteBook 840 G8', 'HP Inc.'), 'hp', 'HP Inc. remains hp');
echo "Result contract tests passed\n";
