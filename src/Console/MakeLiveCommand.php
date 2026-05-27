<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Live Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Live\Console;

/**
 * `ml make:live` — Generate a live component + template stub.
 *
 * @example
 *   ml make:live Counter
 *   ml make:live Posts/Editor --form
 *   ml make:live Dashboard/Stats --lazy
 */
final class MakeLiveCommand
{
    private const string COMPONENT_STUB = <<<'PHP'
    <?php
    declare(strict_types=1);

    namespace {{NAMESPACE}};

    use MonkeysLegion\Live\Attributes\Action;
    use MonkeysLegion\Live\Attributes\State;
    use MonkeysLegion\Live\LiveComponent;
    {{USE_TRAITS}}

    /**
     * {{CLASS_NAME}} live component.
     */
    final class {{CLASS_NAME}} extends LiveComponent
    {
    {{TRAIT_USES}}
        #[State] public string $example = '';

        #[Action]
        public function submit(): void
        {
            // TODO: Implement action
        }

    {{VALIDATION_RULES}}
        public function render(): string
        {
            return $this->view('live.{{TEMPLATE_NAME}}');
        }
    }

    PHP;

    private const string TEMPLATE_STUB = <<<'HTML'
    <div>
        <h2>{{COMPONENT_TITLE}}</h2>

        <input type="text" ml:model.live="example" placeholder="Type here...">

        <p>Value: {{ $example }}</p>

        <button ml:click="submit">Submit</button>

        <div ml:loading>
            Processing...
        </div>
    </div>

    HTML;

    private const string FORM_TEMPLATE_STUB = <<<'HTML'
    <div>
        <h2>{{COMPONENT_TITLE}}</h2>

        <form ml:submit.prevent="submit">
            <div>
                <label for="example">Example</label>
                <input id="example" type="text" ml:model.live.debounce.300ms="example">
                <span data-ml-error="example" style="color: red; display: none;"></span>
            </div>

            <button type="submit" ml:loading.attr.disabled>
                <span ml:loading.remove>Save</span>
                <span ml:loading>Saving...</span>
            </button>
        </form>
    </div>

    HTML;

    /**
     * Execute the command.
     *
     * @param string $name  The component name (e.g., 'Counter', 'Posts/Editor').
     * @param bool   $form  Whether to scaffold with WithValidation.
     * @param bool   $lazy  Whether to mark as lazy-loaded in docs.
     * @param string $basePath The application's base path for components.
     * @param string $templatePath The application's template base path.
     *
     * @return array{component: string, template: string} Created file paths.
     */
    public function execute(
        string $name,
        bool $form = false,
        bool $lazy = false,
        string $basePath = 'app/Live',
        string $templatePath = 'resources/views/live',
    ): array {
        $parts = explode('/', $name);
        $className = array_pop($parts);
        $subNamespace = $parts !== [] ? '\\' . implode('\\', $parts) : '';
        $subDir = $parts !== [] ? '/' . implode('/', $parts) : '';

        $namespace = 'App\\Live' . $subNamespace;
        $templateName = $this->toKebabCase($className);

        // Build use traits
        $useTraits = '';
        $traitUses = '';
        $validationRules = '';

        if ($form) {
            $useTraits = "\nuse MonkeysLegion\\Live\\Concerns\\WithValidation;";
            $traitUses = "    use WithValidation;\n\n";
            $validationRules = <<<'PHP'
                protected function rules(): array
                {
                    return [
                        'example' => 'required|min:3',
                    ];
                }


            PHP;
        }

        // Generate component code
        $componentCode = str_replace(
            ['{{NAMESPACE}}', '{{CLASS_NAME}}', '{{TEMPLATE_NAME}}', '{{USE_TRAITS}}', '{{TRAIT_USES}}', '{{VALIDATION_RULES}}'],
            [$namespace, $className, $templateName, $useTraits, $traitUses, $validationRules],
            self::COMPONENT_STUB,
        );

        // Generate template
        $title = $this->toTitle($className);
        $templateCode = str_replace(
            '{{COMPONENT_TITLE}}',
            $title,
            $form ? self::FORM_TEMPLATE_STUB : self::TEMPLATE_STUB,
        );

        // File paths
        $componentFile = $basePath . $subDir . '/' . $className . '.php';
        $templateFile = $templatePath . '/' . $templateName . '.ml.php';

        // Write files
        $this->writeFile($componentFile, $componentCode);
        $this->writeFile($templateFile, $templateCode);

        return [
            'component' => $componentFile,
            'template' => $templateFile,
        ];
    }

    private function writeFile(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($path, $content);
    }

    private function toKebabCase(string $input): string
    {
        return strtolower((string) preg_replace('/([a-z])([A-Z])/', '$1-$2', $input));
    }

    private function toTitle(string $input): string
    {
        return implode(' ', preg_split('/(?=[A-Z])/', $input, -1, PREG_SPLIT_NO_EMPTY));
    }
}
