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

namespace WSC\SuluMatomoBundle\HttpCache;

use FOS\HttpCache\SymfonyCache\CacheEvent;
use FOS\HttpCache\SymfonyCache\Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SuluMatomoBundle\Config\TrackingConfig;
use WSC\SuluMatomoBundle\Tracking\AiBotTracker;
use WSC\SuluMatomoBundle\Tracking\TrackingTarget;

/**
 * Subscriber für den Sulu-HTTP-Cache (SuluHttpCache, Symfony-HttpCache mit FOSHttpCache-Events).
 *
 * Bei einem Cache-Treffer startet der Kernel nicht, und weder kernel.response noch kernel.terminate
 * werden ausgelöst. POST_HANDLE dagegen feuert für JEDEN Haupt-Request, Treffer wie Fehlschläge.
 * Hier wird deshalb getrackt.
 *
 * Das Tracking-Ziel (Site-ID und Matomo-URL) kann im Cache nicht aus der Konfiguration gelesen
 * werden, weil der Container fehlt. Der Kernel-Listener schreibt es daher als interne Header in jede
 * Website-Antwort. Die Header werden mitgecacht und hier vor der Auslieferung immer entfernt.
 * Fehlen sie, wird nicht getrackt.
 *
 * Registrierung im Projekt in Kernel::getHttpCache():
 *
 *     $this->httpCache->addSubscriber(AiBotCacheSubscriber::fromEnvironment());
 */
final class AiBotCacheSubscriber implements EventSubscriberInterface
{
    public const SITE_ID_HEADER = 'X-WSC-Matomo-Site-Id';

    public const TRACKING_URL_HEADER = 'X-WSC-Matomo-Url';

    /**
     * Marks requests the cache forwards to the kernel. The kernel listener then does not send itself
     * but leaves that to this subscriber.
     */
    public const REQUEST_ATTRIBUTE = '_wsc_matomo_behind_cache';

    /**
     * @var \Closure(\Closure): void
     */
    private readonly \Closure $defer;

    /**
     * @param (\Closure(\Closure): void)|null $defer Runs the task after the response was delivered
     *                                               (default: register_shutdown_function, i.e. after Response::send()
     *                                               and, with PHP-FPM, after fastcgi_finish_request())
     */
    public function __construct(
        private readonly AiBotTracker $tracker,
        ?\Closure $defer = null,
    ) {
        $this->defer = $defer ?? static function (\Closure $task): void {
            register_shutdown_function($task);
        };
    }

    /**
     * Creates the subscriber from environment variables only, as the container does not exist yet.
     */
    public static function fromEnvironment(): self
    {
        return new self(new AiBotTracker(TrackingConfig::fromEnvironment()));
    }

    public static function getSubscribedEvents(): array
    {
        return [
            Events::PRE_FORWARD => 'onPreForward',
            Events::POST_HANDLE => ['onPostHandle', -1024],
        ];
    }

    public function onPreForward(CacheEvent $event): void
    {
        $event->getRequest()->attributes->set(self::REQUEST_ATTRIBUTE, true);
    }

    public function onPostHandle(CacheEvent $event): void
    {
        $response = $event->getResponse();

        if (null === $response) {
            return;
        }

        // Always strip the internal headers, also for sub requests (ESI) and non-bots
        $target = TrackingTarget::create(
            $response->headers->get(self::SITE_ID_HEADER),
            $response->headers->get(self::TRACKING_URL_HEADER),
        );

        $response->headers->remove(self::SITE_ID_HEADER);
        $response->headers->remove(self::TRACKING_URL_HEADER);

        if (null === $target || HttpKernelInterface::MAIN_REQUEST !== $event->getRequestType()) {
            return;
        }

        $request = $event->getRequest();

        if (!$this->tracker->shouldTrack($request)) {
            return;
        }

        $payload = $this->tracker->createPayload($request, $response, $target);
        $tracker = $this->tracker;

        ($this->defer)(static function () use ($tracker, $target, $payload): void {
            try {
                $error = $tracker->send($target, $payload);
            } catch (\Throwable $exception) {
                $error = $exception->getMessage();
            }

            if (null !== $error) {
                // No container logger in the cache layer
                error_log('[wsc/sulu-matomo-bundle] ' . $error);
            }
        });
    }
}
