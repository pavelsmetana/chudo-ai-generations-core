<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use Chudo\AiCore\Catalog\Catalog;
use Chudo\AiCore\Catalog\LegacyCatalogAdapter;
use Chudo\AiCore\Validation\GenerationValidator;

$catalog = Catalog::standard();
assert(count($catalog->networks()) === 9);
assert($catalog->network(9)->id === 'apiyi.gpt-image');
assert(count((new LegacyCatalogAdapter($catalog))->variants(7)) === 3);
(new GenerationValidator($catalog))->validate(6, 'imagen-4.0-generate-001', ['number_of_images' => 3]);
