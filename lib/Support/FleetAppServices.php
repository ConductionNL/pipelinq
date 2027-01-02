<?php

/**
 * FleetAppServices — reach another fleet app's services across the rename of its namespace.
 *
 * Split from FleetAppId, which keeps the id half (installed id, enabled check, app path).
 *
 * The fleet is mid-rename: `openconnector` became `integriq`, `docudesk`
 * became `filinq`, and so on. The new id has landed on each app's
 * `development` branch, but `beta` and `main` still ship the old one, so at
 * any given moment the id a running instance answers to depends on which
 * branch that app was deployed from.
 *
 * That matters because every cross-app reference is a DUCK-TYPED RUNTIME
 * LOOKUP. `IAppManager::isInstalled('openconnector')` against an instance
 * running `integriq` does not error — it returns false, and the integration
 * silently does nothing. A hard swap to the new id has the same failure in
 * the other direction against a beta/main deployment.
 *
 * So neither id alone is correct. This resolver takes a LIST, newest first,
 * and returns whichever the instance actually has. Callers ask for the
 * canonical (new) name and get back the id that is really installed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\Pipelinq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Support;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Resolves services of other fleet apps across the in-flight rename of their namespaces.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
final class FleetAppServices
{

    /**
     * Candidate PHP namespaces per canonical app, NEWEST FIRST.
     *
     * The rename moved each app's PSR-4 root as well as its id, and the two
     * halves break differently. A stale id makes `isInstalled()` answer false;
     * a stale namespace makes `class_exists()` answer false and
     * `ContainerInterface::get()` throw. Both fail into the same silent no-op,
     * because every cross-app binding in this app is wrapped in a catch that
     * exists so the app stays installable without its optional peer.
     *
     * `FleetAppId::resolve()` and `FleetAppId::appPath()` cover the id half. This map covers the
     * class half, and the two are NOT interchangeable: an app can be installed
     * under its new id while a consumer still names its old namespace, which
     * is exactly the state that took thirteen filinq bindings across five apps
     * dark in August 2026 without a single error being logged.
     *
     * Every pair below was read out of that app's own composer.json history,
     * not inferred from its id — `openbuild` shipped `OCA\OpenBuilt`, which no
     * naming rule would have produced.
     *
     * Order is the contract, as it is for CANDIDATES: newest first, old names
     * retained. Dropping an old name here re-breaks every instance still
     * running a release from before that app's rename.
     *
     * @var array<string, list<string>>
     */
    private const NAMESPACES = [
        'integriq' => ['OCA\Integriq', 'OCA\OpenConnector'],
        'filinq'   => ['OCA\Filinq', 'OCA\DocuDesk'],
        'thematiq' => ['OCA\Thematiq', 'OCA\NLDesign'],
        'stackiq'  => ['OCA\Stackiq', 'OCA\SoftwareCatalog'],
        'larpinq'  => ['OCA\Larpinq', 'OCA\LarpingApp'],
        'dossiq'   => ['OCA\Dossiq', 'OCA\Procest'],
        'learniq'  => ['OCA\Learniq', 'OCA\Scholiq'],
        'decidiq'  => ['OCA\Decidiq', 'OCA\Decidesk'],
        'buildiq'  => ['OCA\Buildiq', 'OCA\OpenBuilt'],
        'keepiq'   => ['OCA\Keepiq', 'OCA\Doriath'],
    ];


    /**
     * Every fully-qualified name a class could have, newest namespace first.
     *
     * @param string $canonical Canonical (new) app name, e.g. 'integriq'.
     * @param string $relative  Class name below the app root, e.g. 'Service\CallService'.
     *
     * @return list<string> Candidate FQCNs, newest first; empty when unknown.
     * @spec exclude infrastructure utility with no feature requirement of its own; it is
     *   exercised through the features that call it
     */
    public static function classCandidates(string $canonical, string $relative): array
    {
        $relative   = ltrim($relative, '\\');
        $candidates = [];

        foreach ((self::NAMESPACES[$canonical] ?? []) as $namespace) {
            $candidates[] = $namespace.'\\'.$relative;
        }

        return $candidates;

    }//end classCandidates()


    /**
     * Fetch a service from another fleet app, whatever namespace it ships under.
     *
     * Replaces `$container->get('OCA\SomeOldName\Service\Thing')`, which throws
     * when that app has renamed and — because every call site of that shape is
     * wrapped in a try/catch that degrades gracefully — turns a rename into a
     * feature that quietly stops working rather than an error anybody sees.
     *
     * @param ContainerInterface $container The service container.
     * @param string             $canonical Canonical (new) app name, e.g. 'integriq'.
     * @param string             $relative  Class name below the app root, e.g. 'Service\CallService'.
     *
     * @return object|null The service, or null when no candidate resolves.
     * @spec exclude infrastructure utility with no feature requirement of its own; it is
     *   exercised through the features that call it
     */
    public static function getService(ContainerInterface $container, string $canonical, string $relative): ?object
    {
        return self::firstService(container: $container, candidates: self::classCandidates(canonical: $canonical, relative: $relative));

    }//end getService()


    /**
     * The first candidate the container resolves to an object.
     *
     * @param ContainerInterface $container  The service container.
     * @param list<string>       $candidates Candidate FQCNs, newest first.
     *
     * @return object|null The service, or null when no candidate resolves.
     */
    private static function firstService(ContainerInterface $container, array $candidates): ?object
    {
        foreach ($candidates as $fqcn) {
            try {
                $service = $container->get($fqcn);
                if (is_object($service) === true) {
                    return $service;
                }
            } catch (Throwable $e) {
                // This candidate is not registered — try the next name before
                // concluding the app is absent.
                continue;
            }
        }

        return null;

    }//end firstService()


}//end class
