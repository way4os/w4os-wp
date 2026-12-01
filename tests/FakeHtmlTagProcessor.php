<?php

if (! class_exists('WP_HTML_Tag_Processor')) {
    /** The few methods of WordPress's tag processor the plugin uses, for tests without WordPress. */
    class WP_HTML_Tag_Processor
    {
        /** @var list<array{0:string,1:int}> */
        private array $tags;

        private int $at = -1;

        /** @var array<int,string> */
        private array $changed = [];

        public function __construct(private string $html)
        {
            preg_match_all('/<([a-z][a-z0-9-]*)\b[^>]*>/i', $html, $found, PREG_OFFSET_CAPTURE);
            $this->tags = $found[0];
        }

        public function next_tag(array $query = []): bool
        {
            while (isset($this->tags[++$this->at])) {
                preg_match('/^<([a-z0-9-]+)/i', $this->tags[$this->at][0], $name);
                if (! isset($query['tag_name']) || strcasecmp($name[1], $query['tag_name']) === 0) {
                    return true;
                }
            }

            return false;
        }

        public function get_attribute(string $name): ?string
        {
            return preg_match('/\s'.preg_quote($name, '/').'="([^"]*)"/i', $this->changed[$this->at] ?? $this->tags[$this->at][0], $m) ? $m[1] : null;
        }

        public function add_class(string $class): void
        {
            $tag = $this->changed[$this->at] ?? $this->tags[$this->at][0];
            $this->changed[$this->at] = preg_match('/\sclass="/i', $tag) ? preg_replace('/(\sclass=")([^"]*)"/i', '$1$2 '.$class.'"', $tag) : preg_replace('/^(<[a-z0-9-]+)/i', '$1 class="'.$class.'"', $tag);
        }

        public function get_updated_html(): string
        {
            $html = $this->html;
            foreach (array_reverse($this->changed, true) as $i => $tag) {
                $html = substr_replace($html, $tag, $this->tags[$i][1], strlen($this->tags[$i][0]));
            }

            return $html;
        }
    }
}
