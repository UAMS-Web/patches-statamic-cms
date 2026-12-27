<?php

namespace Tests\Patches;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\View\Antlers\Language\Nodes\AbstractNode;
use Statamic\View\Antlers\Language\Nodes\RecursiveNode;
use Statamic\View\Antlers\Language\Runtime\RuntimeConfiguration;
use Statamic\View\Antlers\Language\Runtime\Tracing\RuntimeTracerContract;
use Statamic\View\Antlers\Language\Runtime\Tracing\TraceManager;
use Tests\Antlers\ParserTestCase;

/**
 * Regression test for statamic-antlers-trace-pairing.patch.
 *
 * Run it from a statamic/cms 6.43.2 checkout: it fails on stock and passes once the patches are applied.
 */
class AntlersTracerPairingTest extends ParserTestCase
{
    #[Test]
    #[DataProvider('templates')]
    public function every_traced_node_exits_as_often_as_it_was_entered(string $template, array $data, string $expected)
    {
        $tracer = new class implements RuntimeTracerContract
        {
            public array $enters = [];

            public array $exits = [];

            public array $labels = [];

            public function onEnter(AbstractNode $node)
            {
                $id = spl_object_id($node);
                $this->enters[$id] = ($this->enters[$id] ?? 0) + 1;
                $this->labels[$id] = class_basename($node).' at line '.$node->startPosition?->line;
            }

            public function onExit(AbstractNode $node, $runtimeContent)
            {
                $id = spl_object_id($node);
                $this->exits[$id] = ($this->exits[$id] ?? 0) + 1;
                $this->labels[$id] ??= class_basename($node).' at line '.$node->startPosition?->line;
            }

            public function onRenderComplete()
            {
            }
        };

        $config = new RuntimeConfiguration();
        $config->traceManager = new TraceManager();
        $config->traceManager->registerTracer($tracer);
        $config->isTracingEnabled = true;

        $output = $this->renderStringWithConfiguration($template, $config, $data);

        $this->assertSame($expected, trim($output));
        $this->assertNotEmpty($tracer->enters, 'The tracer saw no enter, so tracing was not on.');

        $unpaired = [];

        foreach ($tracer->labels as $id => $label) {
            $enters = $tracer->enters[$id] ?? 0;
            $exits = $tracer->exits[$id] ?? 0;

            if ($enters !== $exits) {
                $unpaired[] = "$label: $enters enters, $exits exits";
            }
        }

        $this->assertSame([], $unpaired);
    }

    #[Test]
    public function a_nested_visit_of_the_same_node_does_not_end_the_outer_visit()
    {
        $tracer = new class implements RuntimeTracerContract
        {
            public array $open = [];

            public array $outOfOrder = [];

            public array $recursiveContent = [];

            public function onEnter(AbstractNode $node)
            {
                $this->open[] = $node;
            }

            public function onExit(AbstractNode $node, $runtimeContent)
            {
                if (array_pop($this->open) !== $node) {
                    $this->outOfOrder[] = class_basename($node);
                }

                if ($node instanceof RecursiveNode) {
                    $this->recursiveContent[] = $runtimeContent;
                }
            }

            public function onRenderComplete()
            {
            }
        };

        $config = new RuntimeConfiguration();
        $config->traceManager = new TraceManager();
        $config->traceManager->registerTracer($tracer);
        $config->isTracingEnabled = true;

        $output = $this->renderStringWithConfiguration(
            '{{ items }}<{{ name }}{{ if children }}{{ *recursive children* }}{{ /if }}>{{ /items }}',
            $config,
            ['items' => [['name' => 'a', 'children' => [['name' => 'b', 'children' => [['name' => 'c']]]]]]]
        );

        $this->assertSame('<a<b<c>>>', trim($output));

        // The inner visit renders c, and the outer one renders b with c in it.
        $this->assertSame(['<c>', '<b<c>>'], $tracer->recursiveContent);
        $this->assertSame([], $tracer->outOfOrder, 'A node exited before a node entered inside it.');
        $this->assertSame([], $tracer->open);
    }

    public static function templates(): array
    {
        return [
            'an if, elseif and else chain' => [
                '{{ if a }}A{{ elseif b }}B{{ else }}C{{ /if }}-{{ if b }}B2{{ /if }}',
                ['a' => false, 'b' => true],
                'B-B2',
            ],
            'a condition with no branch taken' => [
                'x{{ if a }}A{{ /if }}y',
                ['a' => false],
                'xy',
            ],
            'a recursive structure' => [
                '{{ items }}<{{ name }}{{ if children }}{{ *recursive children* }}{{ /if }}>{{ /items }}',
                ['items' => [
                    ['name' => 'a', 'children' => [['name' => 'b', 'children' => [['name' => 'c']]], ['name' => 'd']]],
                    ['name' => 'e'],
                ]],
                '<a<b<c>><d>><e>',
            ],
            'an escaped region and a literal region' => [
                '@{{ not_parsed }} {{ noparse }}{{ also_not_parsed }}{{ /noparse }} {{ name }}',
                ['name' => 'n'],
                '{{ not_parsed }} {{ also_not_parsed }} n',
            ],
            'a comment' => [
                'a{{# a comment #}}b{{ name }}',
                ['name' => 'n'],
                'abn',
            ],
        ];
    }
}
