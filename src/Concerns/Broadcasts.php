<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Concerns;

/**
 * Real-time push support via WebSocket channels.
 *
 * When `monkeyslegion-sockets` is installed, components can receive
 * server-pushed updates without polling. A backend event triggers
 * a targeted re-render pushed to every connected client.
 *
 * @example
 *   final class LiveOrders extends LiveComponent
 *   {
 *       use Broadcasts;
 *
 *       protected function channels(): array
 *       {
 *           return ['orders.' . $this->tenantId];
 *       }
 *
 *       #[On('order.created')]
 *       public function onNewOrder(array $order): void
 *       {
 *           $this->refresh();
 *       }
 *   }
 */
trait Broadcasts
{
    /** @var list<string> Subscribed channel names. */
    private array $subscribedChannels = [];

    /**
     * Define the WebSocket channels this component subscribes to.
     *
     * @return list<string> Channel names.
     */
    abstract protected function channels(): array;

    /**
     * Boot the broadcast subscription (called during hydration).
     */
    public function bootBroadcasts(): void
    {
        $this->subscribedChannels = $this->channels();
    }

    /**
     * Get the channels this component is subscribed to.
     *
     * @return list<string>
     */
    public function getSubscribedChannels(): array
    {
        return $this->subscribedChannels;
    }

    /**
     * Check if the component is subscribed to a specific channel.
     */
    public function isSubscribedTo(string $channel): bool
    {
        return in_array($channel, $this->subscribedChannels, true);
    }

    /**
     * Broadcast an event to a specific channel.
     *
     * @param string               $channel The channel name.
     * @param string               $event   The event name.
     * @param array<string, mixed> $data    The event data.
     */
    protected function broadcast(string $channel, string $event, array $data = []): void
    {
        // When monkeyslegion-sockets is available, this dispatches to the
        // socket server. The broadcast effect is accumulated and processed
        // by the middleware after the action completes.
        $effects = $this->getEffects();
        $effects['broadcast'] = $effects['broadcast'] ?? [];
        $effects['broadcast'][] = [
            'channel' => $channel,
            'event' => $event,
            'data' => $data,
        ];
    }
}
