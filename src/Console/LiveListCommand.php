<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Console;

use MonkeysLegion\Live\ComponentRegistry;

/**
 * `ml live:list` — List all registered live components.
 *
 * Displays component class names, state count, action count,
 * and computed method count.
 */
final class LiveListCommand
{
    public function __construct(
        private readonly ComponentRegistry $registry,
    ) {}

    /**
     * Execute the command.
     *
     * @return list<array{class: string, states: int, actions: int, computed: int, listeners: int}>
     */
    public function execute(): array
    {
        $rows = [];

        foreach ($this->registry->getRegistered() as $class) {
            $metadata = $this->registry->resolve($class);

            $rows[] = [
                'class' => $metadata->class,
                'states' => count($metadata->stateProps),
                'actions' => count($metadata->actions),
                'computed' => count($metadata->computed),
                'listeners' => count($metadata->listeners),
            ];
        }

        return $rows;
    }

    /**
     * Format the output as a console table string.
     *
     * @param list<array{class: string, states: int, actions: int, computed: int, listeners: int}> $rows
     */
    public function format(array $rows): string
    {
        if ($rows === []) {
            return "No live components registered.\n";
        }

        $header = sprintf(
            " %-60s │ %6s │ %7s │ %8s │ %9s\n",
            'Component',
            'States',
            'Actions',
            'Computed',
            'Listeners',
        );

        $separator = str_repeat('─', 62) . '┼' . str_repeat('─', 8) . '┼'
            . str_repeat('─', 9) . '┼' . str_repeat('─', 10) . '┼'
            . str_repeat('─', 11) . "\n";

        $output = $separator . $header . $separator;

        foreach ($rows as $row) {
            $output .= sprintf(
                " %-60s │ %6d │ %7d │ %8d │ %9d\n",
                $row['class'],
                $row['states'],
                $row['actions'],
                $row['computed'],
                $row['listeners'],
            );
        }

        $output .= $separator;
        $output .= sprintf(" %d component(s) registered.\n", count($rows));

        return $output;
    }
}
