<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();
require_once dirname(__DIR__) . '/Doctor/Engine/DoctorRunner.php';

use Tools\Doctor\Context\DoctorContext;
use Tools\Doctor\Project\BoardPrep\Checks\DependencyConsistencyCheck;
use Tools\Doctor\Project\BoardPrep\Checks\DependencyFindingClassifier;
use Tools\Doctor\Project\BoardPrep\Checks\ComposerDependencyMetadata;
use Tools\Doctor\Project\Shared\Checks\CallSignatureCheck;
use Tools\Doctor\Snapshot\ProjectSnapshotBuilder;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException('Batch 675 static Doctor precision failed: ' . $message);
};

$snapshot = (new ProjectSnapshotBuilder())->build();
DoctorContext::setSnapshot($snapshot);
$composerMetadata = ComposerDependencyMetadata::load(dirname(__DIR__, 2));
$assert($composerMetadata->isValid(), 'lock-matched Composer runtime metadata is valid: ' . implode('; ', $composerMetadata->errors()));
$assert($composerMetadata->resolution('League\\OAuth2\\Client\\Provider\\GenericProvider') === 'RESOLVED', 'a lock-matched Composer PSR-4 class resolves from its installed package');
$composerResolution = $composerMetadata->resolveReferencedTypes($snapshot->files);
$assert(in_array('League\\OAuth2\\Client\\Provider\\GenericProvider', $composerResolution['resolved_types'], true), 'the OAuth provider constructor parent is among lock-verified runtime references');
$assert($composerMetadata->resolution('League\\OAuth2\\Client\\Provider\\MissingProvider') === 'MISSING_AUTOLOAD_TARGET', 'a nonexistent class in an installed dependency namespace remains missing');
$assert($composerMetadata->resolution('App\\Services\\Accounts\\MissingApplicationClass') === 'UNMAPPED', 'an unresolved internal class is not treated as a Composer dependency');
$oauthClientPath = dirname(__DIR__, 2) . '/app/Services/Accounts/SocialOAuthClient.php';
$oauthProviderPath = dirname(__DIR__, 2) . '/app/Services/Accounts/GoogleOAuthProvider.php';
$oauthClientLines = file($oauthClientPath, FILE_IGNORE_NEW_LINES);
$providerConstructionLines = [];
foreach ($oauthClientLines ?: [] as $lineNumber => $sourceLine) {
    if (str_contains($sourceLine, 'new GoogleOAuthProvider(')) $providerConstructionLines[] = $lineNumber + 1;
}
$assert(count($providerConstructionLines) === 1, 'the OAuth client has one source call to its Google provider subclass');
$inheritedConstructorIssue = [
    'file' => $oauthClientPath,
    'line' => $providerConstructionLines[0],
    'message' => 'App\\Services\\Accounts\\GoogleOAuthProvider::__construct() does not exist',
];
$googleProviderSymbol = 'App\\Services\\Accounts\\GoogleOAuthProvider';
$verifiedConstructorClassification = DependencyFindingClassifier::classify(
    $inheritedConstructorIssue,
    [$googleProviderSymbol => ['file' => $oauthProviderPath]],
    $composerResolution['resolved_types']
);
$assert(($verifiedConstructorClassification['classification'] ?? '') === 'FIXED_ANALYZER', 'a constructor inherited from a lock-verified Composer parent is classified from reflection and exact source');
$unverifiedConstructorClassification = DependencyFindingClassifier::classify(
    $inheritedConstructorIssue,
    [$googleProviderSymbol => ['file' => $oauthProviderPath]],
    []
);
$assert($unverifiedConstructorClassification === null, 'an inherited constructor is not excused when its declaring Composer class is unverified');
$dependency = (new DependencyConsistencyCheck())->run();
$signature = (new CallSignatureCheck())->run();
$assert($dependency->status === 'PASS', 'dependency findings have no unresolved entries');
$dependencyCounts = [];
foreach ($dependency->details as $detail) {
    if (preg_match('/\A(Raw analyzer findings|FIXED_ANALYZER|JUSTIFIED_DYNAMIC|UNRESOLVED): (\d+)\z/', $detail, $match) === 1) {
        $dependencyCounts[$match[1]] = (int) $match[2];
    }
}
$assert(isset($dependencyCounts['Raw analyzer findings'], $dependencyCounts['FIXED_ANALYZER'], $dependencyCounts['JUSTIFIED_DYNAMIC'], $dependencyCounts['UNRESOLVED'])
    && $dependencyCounts['Raw analyzer findings'] === $dependencyCounts['FIXED_ANALYZER'] + $dependencyCounts['JUSTIFIED_DYNAMIC'] + $dependencyCounts['UNRESOLVED']
    && $dependencyCounts['FIXED_ANALYZER'] > 0
    && $dependencyCounts['JUSTIFIED_DYNAMIC'] > 0
    && $dependencyCounts['UNRESOLVED'] === 0,
    'Every raw dependency finding must remain visible in exactly one classification, with no unresolved entries.');
$assert($signature->status === 'PASS', 'call signatures have no unresolved entries');
$assert(in_array('FIXED_ANALYZER variadic methods: 8', $signature->details, true), 'only eight over-arity calls to true variadic methods are classified as analyzer artifacts');
$assert(in_array('JUSTIFIED_DYNAMIC verified spread forwarding: 1', $signature->details, true), 'the one verified spread-forwarding call is classified separately');
$assert(DependencyFindingClassifier::isVariadicArgumentCountFalsePositive('ContentPriorityService', 'key', 4, $snapshot->classMap), 'a true variadic target with scanner-rejected extra arguments is identified');
$assert(!DependencyFindingClassifier::isVariadicArgumentCountFalsePositive('QuestionCoverageService', 'taxonomyOrphans', 1, $snapshot->classMap), 'a non-variadic target is never excused as variadic');

$aliasFile = tempnam(sys_get_temp_dir(), 'b675-alias-');
$globalFile = tempnam(sys_get_temp_dir(), 'b675-global-');
$externalFile = tempnam(sys_get_temp_dir(), 'b675-external-');
$missingExternalFile = tempnam(sys_get_temp_dir(), 'b675-missing-external-');
$falseMatchFile = tempnam(sys_get_temp_dir(), 'b675-near-');
$unknownFile = tempnam(sys_get_temp_dir(), 'b675-unknown-');
$interpolatedClosureFile = tempnam(sys_get_temp_dir(), 'b675-interpolated-closure-');
if ($aliasFile === false || $globalFile === false || $externalFile === false || $missingExternalFile === false || $falseMatchFile === false || $unknownFile === false || $interpolatedClosureFile === false) {
    throw new RuntimeException('Unable to create bounded analyzer test fixtures.');
}
try {
    file_put_contents($aliasFile, "<?php\nnamespace Batch675Fixture;\nuse App\\Core\\App;\n\\App\\Services\\Shared\\TaxonomyStorageService::label('boards', 'civil-service');\n");
    $alias = DependencyFindingClassifier::classify([
        'file' => $aliasFile,
        'line' => 4,
        'message' => 'Referenced class App\\Core\\App\\Services\\Shared\\TaxonomyStorageService cannot be resolved',
    ], []);
    $assert(($alias['classification'] ?? '') === 'FIXED_ANALYZER', 'an import-alias expansion false positive is recognized from its exact source token');

    file_put_contents($globalFile, "<?php\nnamespace Batch675Fixture;\n\\QuizSpecification::class;\n");
    $global = DependencyFindingClassifier::classify([
        'file' => $globalFile,
        'line' => 3,
        'message' => 'Referenced type Batch675Fixture\\QuizSpecification cannot be resolved',
    ], ['QuizSpecification' => ['file' => $globalFile]]);
    $assert(($global['classification'] ?? '') === 'FIXED_ANALYZER', 'an explicitly root-qualified global type is resolved without the file namespace');

    file_put_contents($externalFile, "<?php\nnamespace Batch675Fixture;\n\\League\\OAuth2\\Client\\Provider\\GenericProvider::class;\n");
    $external = DependencyFindingClassifier::classify([
        'file' => $externalFile,
        'line' => 3,
        'message' => 'Referenced class Batch675Fixture\\League\\OAuth2\\Client\\Provider\\GenericProvider cannot be resolved',
    ], []);
    $assert(($external['classification'] ?? '') === 'FIXED_ANALYZER', 'a fully qualified Composer class is not prefixed with the source namespace');

    file_put_contents($missingExternalFile, "<?php\nnamespace Batch675Fixture;\n\\League\\OAuth2\\Client\\Provider\\MissingProvider::class;\n");
    $missingExternal = DependencyFindingClassifier::classify([
        'file' => $missingExternalFile,
        'line' => 3,
        'message' => 'Referenced class Batch675Fixture\\League\\OAuth2\\Client\\Provider\\MissingProvider cannot be resolved',
    ], []);
    $assert($missingExternal === null, 'a missing class under a valid Composer namespace is not silently classified as resolved');

    file_put_contents($falseMatchFile, "<?php\nnamespace Batch675Fixture;\n\\Unrelated\\QuizSpecification::class;\n");
    $nearMiss = DependencyFindingClassifier::classify([
        'file' => $falseMatchFile,
        'line' => 3,
        'message' => 'Referenced type Batch675Fixture\\QuizSpecification cannot be resolved',
    ], ['Unrelated\\QuizSpecification' => ['file' => $falseMatchFile]]);
    $assert($nearMiss === null, 'a different FQCN with the same short name is not silently classified');

    file_put_contents($unknownFile, "<?php\nnamespace Batch675Fixture;\n\\Missing\\UnknownDependency::class;\n");
    $unknown = DependencyFindingClassifier::classify([
        'file' => $unknownFile,
        'line' => 3,
        'message' => 'Referenced class Batch675Fixture\\Missing\\UnknownDependency cannot be resolved',
    ], []);
    $assert($unknown === null, 'a genuinely unresolved root-qualified dependency remains unclassified and therefore fails the Doctor check');

    file_put_contents($interpolatedClosureFile, <<<'PHP'
<?php
namespace Batch675Fixture;
final class ClosureStorageContract
{
    private function withMutationLock(callable $callback): mixed { return $callback(); }
    private function persistRecord(string $id, string $first, string $second): void {}
    public function update(string $id): void
    {
        $this->withMutationLock(function () use ($id): void {
            $message = "Update completed for {$id}";
            $this->persistRecord($id, 'first', 'second');
        });
    }
}
PHP);
    $closureScan = \Tools\Doctor\Scanners\DependencyConsistencyScanner::scan(
        [$interpolatedClosureFile],
        new \Tools\Doctor\Scanners\DependencyConsistency\DependencyConsistencyPolicy(
            roots: [rtrim(dirname($interpolatedClosureFile), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR]
        )
    );
    $assert(($closureScan['issues'] ?? []) === [], 'commas in a closure body after string interpolation are not top-level method arguments: ' . json_encode($closureScan['issues'] ?? []));
} finally {
    @unlink($aliasFile);
    @unlink($globalFile);
    @unlink($externalFile);
    @unlink($missingExternalFile);
    @unlink($falseMatchFile);
    @unlink($unknownFile);
    @unlink($interpolatedClosureFile);
}

$questionCoverageFile = dirname(__DIR__, 2) . '/app/Services/Shared/QuestionCoverageService.php';
$questionCoverageLines = file($questionCoverageFile, FILE_IGNORE_NEW_LINES);
$forwardingCallLines = [];
foreach ($questionCoverageLines ?: [] as $lineNumber => $sourceLine) {
    if (preg_match('/taxonomy_orphans.*self::taxonomyOrphans\(\.\.\.\$groups\)/', $sourceLine) === 1) {
        $forwardingCallLines[] = $lineNumber + 1;
    }
}
$assert(count($forwardingCallLines) === 1, 'the six-group caller remains the sole spread-forwarding path');
$forwarding = DependencyFindingClassifier::isVerifiedVariadicForwarding(
    './app/Services/Shared/QuestionCoverageService.php',
    $forwardingCallLines[0],
    'App\\Services\\Shared\\QuestionCoverageService',
    'taxonomyOrphans',
    $snapshot->classMap
);
$assert($forwarding, 'the six-group caller proves the sole spread-forwarding path');
echo "BATCH675_STATIC_DOCTOR_PRECISION=PASS\n";
