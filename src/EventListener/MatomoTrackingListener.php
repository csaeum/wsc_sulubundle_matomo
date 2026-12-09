<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu Matomo Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluMatomoBundle\EventListener;

use Psr\Log\LoggerInterface;
use Sulu\Component\HttpKernel\SuluKernel;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;
use WSC\SuluMatomoBundle\HttpCache\AiBotCacheSubscriber;
use WSC\SuluMatomoBundle\Tracking\AiBotTracker;
use WSC\SuluMatomoBundle\Tracking\TrackingTarget;
use WSC\SuluMatomoBundle\Tracking\TrackingTargetResolver;

/**
 * Zwei Betriebsarten:
 *
 *  1. Hinter dem Sulu-HTTP-Cache (Request ist vom AiBotCacheSubscriber markiert):
 *     Der Listener schreibt nur das Tracking-Ziel als interne Header in die Antwort. Getrackt wird im
 *     Cache, damit auch spätere Cache-Treffer erfasst werden.
 *
 *  2. Ohne HTTP-Cache (Dev, Varnish):
 *     Der Listener baut die Payload in kernel.response und sendet sie in kernel.terminate, also nach
 *     der Auslieferung an den Bot.
 *
 * Läuft nur im Sulu-Kontext "website".
 */
final class MatomoTrackingListener implements ResetInterface
{
    /**
     * @var array{TrackingTarget, array<string, int|string>}|null
     */
    private ?array $pending = null;

    public function __construct(
        private readonly AiBotTracker $tracker,
        private readonly TrackingTargetResolver $targetResolver,
        private readonly string $suluContext,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    #[AsEventListener(KernelEvents::RESPONSE, priority: -1024)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()
            || SuluKernel::CONTEXT_WEBSITE !== $this->suluContext
            || !$this->tracker->getConfig()->isActive()
        ) {
            return;
        }

        $request = $event->getRequest();
        $target = $this->targetResolver->resolve($request);

        if (null === $target) {
            return;
        }

        if (true === $request->attributes->get(AiBotCacheSubscriber::REQUEST_ATTRIBUTE)) {
            // Also for non-bots: the response may be cached and delivered to a bot later
            $headers = $event->getResponse()->headers;
            $headers->set(AiBotCacheSubscriber::SITE_ID_HEADER, (string) $target->siteId);
            $headers->set(AiBotCacheSubscriber::TRACKING_URL_HEADER, $target->trackingUrl);

            return;
        }

        if ($this->tracker->shouldTrack($request)) {
            $this->pending = [$target, $this->tracker->createPayload($request, $event->getResponse(), $target)];
        }
    }

    #[AsEventListener(KernelEvents::TERMINATE)]
    public function onKernelTerminate(TerminateEvent $event): void
    {
        if (null === $this->pending) {
            return;
        }

        [$target, $payload] = $this->pending;
        $this->pending = null;

        try {
            $error = $this->tracker->send($target, $payload);
        } catch (\Throwable $exception) {
            $error = $exception->getMessage();
        }

        if (null !== $error) {
            $this->logger?->warning('Matomo AI bot tracking failed: ' . $error);
        }
    }

    public function reset(): void
    {
        $this->pending = null;
    }
}
