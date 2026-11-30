<?php

declare(strict_types=1);

namespace Golo;

abstract class Controller
{
    protected Loader $load;
    protected Request $request;
    protected Response $response;
    protected PathResolver $paths;
    protected Session $session;
    protected array $shared = [];

    public function __construct(Request $request, Response $response, PathResolver $paths, Session $session)
    {
        $this->request = $request;
        $this->response = $response;
        $this->paths = $paths;
        $this->session = $session;
        $this->load = new Loader($paths, $this);
        $this->boot();
    }

    /**
     * Lifecycle hook for child controllers.
     * Override this instead of __construct().
     */
    protected function boot(): void
    {
    }

    public function view(string $view, array $data = [], bool $return = false): ?string
    {
        return $this->load->view($view, $data, $return);
    }

    public function partial(string $view, array $data = []): void
    {
        $this->load->partial($view, $data);
    }

    public function render(string $view, string $layout, array $data = []): void
    {
        $this->processNavigationStack();

        $data = array_merge($this->shared, $data);

        if (str_ends_with($_SERVER['HTTP_HOST'] ?? '', '.local')) {
            $this->autoGenerateIdeHelper($data);
        }

        $capturedContent = $this->load->view($view, $data, true);
        $this->shared['content'] = $capturedContent;

        $this->load->view($layout, $this->shared);
    }

    public function getShared(): array
    {
        return $this->shared;
    }

    private function processNavigationStack(): void
    {
        $host = $_SERVER['HTTP_HOST'] ?? null;
        $requestUri = $_SERVER['REQUEST_URI'] ?? null;

        if ($host !== null && $requestUri !== null) {
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
            $currentUrl = "{$protocol}://{$host}{$requestUri}";

            $history = $this->session->get('nav_stack_history') ?? [];

            if (empty($history) || end($history) !== $currentUrl) {
                $history[] = $currentUrl;

                if (count($history) > 10) {
                    array_shift($history);
                }

                $this->session->set('nav_stack_history', $history);
            }

            $count = count($history);
            $defaultBack = (string) Config::get('default_back_url', '/');
            $this->shared['backUrl'] = ($count >= 2) ? $history[$count - 2] : base_url($defaultBack);
        } else {
            $defaultBack = (string) Config::get('default_back_url', '/');
            $this->shared['backUrl'] = base_url($defaultBack);
        }
    }

    private function autoGenerateIdeHelper(array $data): void
    {
        $helperPath = $this->paths->path('_ide_views.php');

        if (file_exists($helperPath)) {
            $fileContent = (string) file_get_contents($helperPath);
        } else {
            $fileContent = "<?php\n// Automated Framework View Variables Mapping\n";
        }

        $updated = false;
        foreach ($data as $key => $value) {
            if (!is_string($key) || !preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/', $key)) {
                continue;
            }

            if (!str_contains($fileContent, "\${$key} =")) {
                $type = gettype($value);
                $varType = $type === 'object' ? '\\' . get_class($value) : $type;

                $fileContent .= "\${$key} = null; // Type: {$varType}\n";
                $updated = true;
            }
        }

        if ($updated) {
            @file_put_contents($helperPath, $fileContent);
        }
    }
}
