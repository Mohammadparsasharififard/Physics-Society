<?php
declare(strict_types=1);

/** The owner's files may be rehearsed privately on loopback. Public distribution needs clearance. */
function learnDistributionApproved(string $collection): bool
{
    $flags = [
        'association' => 'QCAT_HANDOUT_DISTRIBUTION_APPROVED',
        'phet' => 'QCAT_PHET_DISTRIBUTION_APPROVED',
    ];
    if (!isset($flags[$collection])) return false;
    $local = Config::get('APP_ENV') === 'staging'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true);
    return $local || Config::getBool($flags[$collection], false);
}

