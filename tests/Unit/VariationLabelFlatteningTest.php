<?php

namespace Tests\Unit;

use App\CentralLogics\Helpers;
use PHPUnit\Framework\TestCase;

/**
 * `carts.variation` and the frozen variation on an order line are free-form JSON, written by
 * several versions of the cart over the years. The readers documented two shapes -- the named
 * food group `{"name":"Size","values":{"label":["Half"]}}` and the flat `{"type":"200gm"}` --
 * and assumed every `label` entry was a plain string.
 *
 * A row holding `[["Full"]]` or `[{"en":"Full"}]` reached `(string) $label` / `implode()` and
 * threw "Array to string conversion", which is not a wrong price but a **500**: the whole
 * checkout summary for that cart, and place_order after it.
 *
 * Both readers now flatten to the scalar leaves. These cases are the contract.
 */
class VariationLabelFlatteningTest extends TestCase
{
    public static function shapes(): array
    {
        return [
            'the documented food shape'   => [['name' => 'Size', 'values' => ['label' => ['Half']]], 'Half'],
            'the documented flat shape'   => [['type' => '200gm'], '200gm'],
            'several labels keep joining' => [['values' => ['label' => ['Half', 'Full']]], 'Half-Full'],
            'a label wrapped in an array' => [['values' => ['label' => [['Full']]]], 'Full'],
            'a label held as an object'   => [['values' => ['label' => [['en' => 'Full']]]], 'Full'],
            'a type held as an array'     => [['type' => ['200gm']], '200gm'],
            'no label at all'             => [['values' => ['label' => []]], null],
            'an empty nested label'       => [['values' => ['label' => [[]]]], null],
            'not an array'                => ['nonsense', null],
            'null'                        => [null, null],
        ];
    }

    /** @dataProvider shapes */
    public function test_a_variation_resolves_to_a_type_without_throwing(mixed $match, ?string $expected): void
    {
        $this->assertSame($expected, Helpers::variationType($match));
    }

    /**
     * The two readers must agree: the BOGO line key and the variation type are built from the
     * same stored value, and a shape that one survives must not bring the other down.
     */
    public function test_the_bogo_line_key_survives_the_same_shapes(): void
    {
        $subject = new class
        {
            use \App\Traits\Promotion\HandlesBogoPricing;

            public function key($variations): string
            {
                return $this->bogoLineIdentity('item', 1, $variations, []);
            }
        };

        foreach ([
            [['name' => 'Size', 'values' => ['label' => ['Half']]]],
            [['name' => 'Size', 'values' => ['label' => [['Full']]]]],
            [['name' => 'Size', 'values' => ['label' => [['en' => 'Full']]]]],
            [['type' => ['200gm']]],
        ] as $variations) {
            $this->assertIsString($subject->key($variations));
        }

        // Distinctness is the point of the key: two different variations of one item must not
        // collapse together, or an enrolled line matches the wrong cart row.
        $this->assertNotSame(
            $subject->key([['values' => ['label' => [['Full']]]]]),
            $subject->key([['values' => ['label' => [['Half']]]]]),
        );
    }
}
