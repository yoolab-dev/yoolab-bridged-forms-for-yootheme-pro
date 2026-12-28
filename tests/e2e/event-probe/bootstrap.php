<?php

/*
 * Test add-on: listens to the events of Bfforms\Events the way a real one does (a YOOtheme module)
 * and writes what it receives to events.jsonl next to this file, for e2e_wp.py and e2e_joomla.py. Those
 * scripts install it and remove it. LOCAL LABS ONLY: it writes personal data to a file.
 */

namespace BfformsEventProbe;

use Bfforms\Builder\SyncedForm;
use Bfforms\Submit\Submission;

defined('ABSPATH') || defined('_JEXEC') || exit();

if (!class_exists(Probe::class, false)) {
    final class Probe
    {
        /** @param Submission $s not a type hint: YOOtheme's container would try to build it */
        public function submitted(object $s): void
        {
            $consents = [];
            foreach ($s->fields as $field) {
                if ($s->consented($field->id)) {
                    $consents[] = $field->id;
                }
            }
            self::write(['event' => 'submitted', 'consents' => $consents, 'types' => array_column($s->fields, 'type', 'id')] + get_object_vars($s));
            // A broken add-on: the visitor must still see "sent".
            if (str_contains((string) json_encode($s->values), 'Break the add-on')) {
                throw new \RuntimeException('Probe failure');
            }
        }

        /** @param SyncedForm $f same */
        public function synced(object $f): void
        {
            self::write(['event' => 'synced'] + get_object_vars($f));
        }

        /** Adds a setting to the Form element, as the newsletter add-on will. */
        public function type(array $type): array
        {
            if (($type['name'] ?? '') === 'bfforms_canvas') {
                $type['fields']['probe_list'] = ['label' => 'Probe list'];
                $type['fieldset']['default']['fields'][] = ['title' => 'Probe', 'fields' => ['probe_list']];
            }

            return $type;
        }

        private static function write(array $row): void
        {
            unset($row['fields']);
            file_put_contents(__DIR__ . '/events.jsonl', json_encode($row) . "\n", FILE_APPEND);
        }
    }
}

return [
    'events' => [
        'bfforms.submitted' => [Probe::class => '@submitted'],
        'bfforms.synced' => [Probe::class => '@synced'],
        'builder.type' => [Probe::class => '@type'],
    ],
    'services' => [
        Probe::class => fn(): Probe => new Probe(),
    ],
];
