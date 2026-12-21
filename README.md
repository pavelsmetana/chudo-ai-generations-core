# Chudo AI Core

Общая PHP-библиотека технического каталога моделей и интеграций генерации изображений для приложений Chudo.

## Границы ответственности

Библиотека описывает интеграции и технические возможности моделей, проверяет параметры и предоставляет сериализуемый каталог. Приложение хранит собственные API-ключи и передаёт выбранный ключ клиенту интеграции. Приложение также управляет очередями, доступностью моделей, настройками пользователей и файлами.

## Каталог

```php
use Chudo\AiCore\Catalog\Catalog;
use Chudo\AiCore\Catalog\LegacyCatalogAdapter;
use Chudo\AiCore\Validation\GenerationValidator;

$catalog = Catalog::standard();
$network = $catalog->network('google.gemini');
$model = $network->model('gemini-3.1-flash-image-preview');
$options = $model->validate(['image_size' => '2K', 'aspect_ratio' => '3:2']);
$allNetworks = $catalog->toArray();

// Временная форма совместимости для текущего API face-manager
$variants = (new LegacyCatalogAdapter($catalog))->variants(7);
```

`GenerationValidator` проверяет, что интеграция и модель существуют, а переданные параметры и значения поддерживаются каталогом. Допуск конкретной модели пользователям и ограничения приложения должны применяться до этой проверки.

## Состав каталога

Числовые ID 1–9 сохранены для сопоставления с текущими БД. Строковые идентификаторы интеграций: `test`, `google.gemini`, `openai.gpt-image`, `google.gemini.batch`, `apiyi.gemini`, `google.imagen`, `byteplus.seedream`, `apiyi.seedream`, `apiyi.gpt-image`.

Каталог моделей перенесён из `GenerationOptions` face-manager и актуальных адаптеров chudo-ai. Форматы запросов адаптеров перенесены в HTTP-клиент пакета. Сведения о технических возможностях провайдеров нужно дополнительно сверять с актуальной документацией перед production-подключением.

## HTTP-клиент генерации

Пакет содержит синхронные HTTP-запросы к Google Gemini, Google Imagen, OpenAI GPT Image, SeeDream/BytePlus, а также вариантам APIYI. Вызов принимает ключ API от приложения и возвращает одну или несколько пар бинарных данных/MIME-типа.

```php
use Chudo\AiCore\Model\GenerationRequest;
use Chudo\AiCore\Provider\GenerationClient;

$client = GenerationClient::create($httpClient);
$result = $client->generate(new GenerationRequest(
    network: 'google.gemini',
    model: 'gemini-3.1-flash-image-preview',
    prompt: 'Сделай фон зимним',
    apiKey: $selectedKey,
    images: [$inputImage],
    options: ['image_size' => '2K', 'aspect_ratio' => '3:2'],
));
$binary = $result->firstImage()->binary;
```

Для Gemini Batch используется `GeminiBatchClient`. Метод `submit()` возвращает состояние с URL задания и временем отправки. Метод `poll($batch, $apiKey)` возвращает `null`, пока задание выполняется, и исходный ответ провайдера после завершения. Приложение сохраняет API-ключ по своим правилам и передаёт его для проверки.

Интеграции Test и Batch не поддерживаются методом синхронного `GenerationClient::generate()`. Test остаётся локальной возможностью приложения. Batch обслуживает `GeminiBatchClient`.

## Подключение из Composer

После публикации пакета в приватном VCS-репозитории добавить в приложение:

```json
{
  "repositories": [{
    "type": "vcs",
    "url": "https://github.com/pavelsmetana/chudo-ai-core.git"
  }],
  "require": { "chudo/ai-generations-core": "^0.1" }
}
```

Затем выполнить `composer update chudo/ai-generations-core`. Сейчас отдельный удалённый репозиторий не создан, поэтому Composer VCS-установка и обновление приложений ещё не настроены.
