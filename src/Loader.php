<?php

declare(strict_types=1);

namespace Golo;

class Loader
{
    protected Controller $controller;
    protected PathResolver $paths;
    protected array $vars = [];

    public function __construct(PathResolver $paths, Controller $controller)
    {
        $this->paths = $paths;
        $this->controller = $controller;
    }

    public function view(string $view, array $data = [], bool $return = false): ?string
    {
        $currentScope = array_merge(
            Config::$settings,
            $this->controller->getShared(),
            $this->vars,
            $data
        );

        $output = $this->render($view, $currentScope);

        if ($return) {
            return $output;
        }

        echo $output;
        return null;
    }

    public function partial(string $view, array $data = []): void
    {
        $currentScope = array_merge(
            Config::$settings,
            $this->controller->getShared(),
            $this->vars,
            $data
        );

        echo $this->render($view, $currentScope);
    }

    protected function render(string $__view, array $__data = []): string
    {
        $__view = str_replace('.', '/', $__view);
        $__path = $this->paths->view("{$__view}.php");

        if (!file_exists($__path)) {
            throw new \Exception("View not found: {$__path}");
        }

        $__closure = function ($__file, $__vars) {
            extract($__vars, EXTR_OVERWRITE);
            require $__file;
        };

        $__closure = $__closure->bindTo($this->controller, get_class($this->controller));

        ob_start();
        try {
            $__closure($__path, $__data);
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return ob_get_clean() ?: '';
    }
}
