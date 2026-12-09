<?php

declare(strict_types=1);

putenv('APP_ENV=testing');
putenv('APP_DEBUG=false');
putenv('BOARDPREP_ACCOUNTS_ENABLED=false');

require_once dirname(__DIR__) . '/Doctor/Project/BoardPrep/Simulation/HttpSimulator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use Tools\Doctor\Project\BoardPrep\Simulation\HttpSimulator;

$http = new HttpSimulator(dirname(__DIR__, 2) . '/public/index.php');
$local = ['REMOTE_ADDR' => '127.0.0.1'];
$remote = ['REMOTE_ADDR' => '192.0.2.42'];

$page = $http->request('GET', '/question-audit', [], [], $local);
if ($page['status'] !== 200 || !str_contains($page['output'], 'Question Audit Center')) {
    throw new RuntimeException('Loopback developer access could not load the Question Audit Center.');
}
$questions = json_decode((string) file_get_contents($http->storagePath() . '/questions.json'), true);
$question = is_array($questions) ? reset($questions) : null;
if (!is_array($question) || !isset($question['id'])) {
    throw new RuntimeException('The isolated HTTP fixture has no question for the audit detail route.');
}
$detail = $http->request('GET', '/question-audit/question', [
    'id' => (string) $question['id'], 'source' => 'CANONICAL',
], [], $local);
if ($detail['status'] !== 200 || !str_contains($detail['output'], 'Current answer key')
    || !str_contains($detail['output'], 'Automated findings and historical review')
    || str_contains($detail['output'], 'AUDIT_OPERATION_FAILED')) {
    throw new RuntimeException('The local question audit detail view could not render the inspected question (HTTP '
        . $detail['status'] . '): ' . substr(strip_tags($detail['output']), 0, 360));
}
$deniedPage = $http->request('GET', '/question-audit', [], [], $remote);
if ($deniedPage['status'] !== 404) {
    throw new RuntimeException('A non-loopback host could access the Question Audit Center.');
}
$deniedDetail = $http->request('GET', '/question-audit/question', [
    'id' => (string) $question['id'], 'source' => 'CANONICAL',
], [], $remote);
if ($deniedDetail['status'] !== 404) {
    throw new RuntimeException('A non-loopback host could inspect private audit question details.');
}
$deniedExport = $http->request('GET', '/question-audit/export?format=csv', [], [], $remote);
if ($deniedExport['status'] !== 404) {
    throw new RuntimeException('A non-loopback host could export private audit findings.');
}
$deniedRun = $http->request('POST', '/question-audit/run', [], ['mode' => 'all'], $remote);
if ($deniedRun['status'] !== 404) {
    throw new RuntimeException('A non-loopback host could start a private audit run.');
}
$missingCsrf = $http->request('POST', '/question-audit/run', [], ['mode' => 'all'], $local);
if ($missingCsrf['status'] !== 403) {
    throw new RuntimeException('A local audit run accepted a request without a valid CSRF token.');
}

echo "[PASS] The Question Audit Center, question details, and exports are loopback-only, and audit execution requires CSRF.\n";
