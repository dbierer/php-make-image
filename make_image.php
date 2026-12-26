<?php
/*
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 * 
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * 
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston,
 * MA 02110-1301, USA.
 * 
 */
class UsageError extends RuntimeException {}

$class = new class () {
    /**
     * Creates a new image, or modifies an existing one (--image), through OpenRouter's image
     * API. With --generate-prompt it writes a detailed image prompt file with a text model
     * instead. Called by make_image.sh.
     */
    const DEFAULT_MODEL  = 'bytedance-seed/seedream-5-0-flash';
    const FALLBACK_MODEL = 'bytedance-seed/seedream-5-5';
    const DEFAULT_TYPE   = 'png';
    const DEFAULT_HEIGHT = 1024;
    const DEFAULT_WIDTH  = 1024;
    const TEXT_MODEL     = 'z-ai/glm-5.3:free';       // these two are for --generate-prompt
    const TEXT_FALLBACK  = 'qwen/qwen4-35b-a3b';
    const CONFIG_FILE    = 'make_image.json';         // interactive mode's settings, in the current directory
    const TYPES          = ['jpg', 'gif', 'webp', 'png'];
    const MIN_SIDE       = 64;                        // limits for --framing, in pixels
    const MAX_SIDE       = 8192;
    const MAX_IMAGE_SIDE = 2048;                      // larger reference images are scaled down to this
    const IMAGE_TIMEOUT  = 600;
    // Used only if the model list can't be fetched
    const RATIOS         = ['1:1', '2:3', '3:2', '3:4', '4:3', '4:5', '5:4', '9:16', '16:9'];
    const TIERS          = ['1K', '2K'];
    const PROMPT_IMAGE   = 'Recreate the reference image with better clarity, detail, lighting and color balance. '
        . 'Keep the subjects, setting, composition and style faithful to the image.';

    const DEFAULTS = [
        'image' => null, 'type' => self::DEFAULT_TYPE, 'framing' => null,
        'model' => self::DEFAULT_MODEL, 'prompt' => null, 'generate-prompt' => null,
        'text-model' => self::TEXT_MODEL, 'output' => null,
    ];
    const PROMPT_REQ_EDIT = <<<'TXT'
    You are a photo retoucher writing instructions for an AI image editing model. Expand the user's
    barebones description of a change into precise editing instructions for the attached image.

    - Keep everything the user specified. Change nothing they did not ask to change.
    - The image model gets the same image. Refer to it as "the reference image", and do not
      guess who anyone is.
    - Describe only what can be seen. Be concrete: no vague praise such as "stunning".
    - Avoid adding text to the image unless the user asks for it; quote wanted text exactly.
    - Keep the whole prompt under about 250 words.
    TXT;
    const PROMPT_REQ_NEW = <<<'TXT'
    You are an art director writing prompts for an AI image generation model. Expand the user's
    barebones description into a precise prompt for one still image.

    - Keep everything the user specified. Fill gaps with choices that suit it; add no new story.
    - Describe a single moment, and only what can be seen. Be concrete: no vague praise such as
      "stunning".
    - Compose for the given image size.
    - Avoid text in the image unless the user asks for it; quote wanted text exactly.
    - Keep the whole prompt under about 250 words.
    TXT;
    const PROMPT_FIELDS_EDIT = [
        'change'      => ['Change', 'Exactly what to add, remove, replace or restyle, and where in the image'],
        'keep'        => ['Keep unchanged', 'The people, objects, setting, composition and colors that must stay as they are'],
        'integration' => ['Integration', 'How the change matches the light, shadows, perspective, scale and texture of the image'],
        'style'       => ['Style', 'Overall visual style and texture of the result'],
        'avoid'       => ['Avoid', 'Short list of things that must not appear or happen'],
    ];
    const PROMPT_FIELDS_NEW = [
        'scene'       => ['Scene', 'Setting, time of day, weather and mood'],
        'subjects'    => ['Subjects', 'Who or what is in the image, with concrete visual detail, pose and expression'],
        'composition' => ['Composition', 'Placement of the subjects, foreground, background and empty space'],
        'camera'      => ['Camera', 'Shot size, angle, lens look and depth of field; or the viewpoint, if not photographic'],
        'lighting'    => ['Lighting and color', 'Light sources, direction, quality and color palette'],
        'style'       => ['Style', 'Medium, overall visual style and texture'],
        'avoid'       => ['Avoid', 'Short list of things that must not appear'],
    ];

    /** Names in {braces} are filled in by help(). */
    const HELP = <<<'TXT'
    Usage: ./make_image.sh [options]        (any options, in any order)
           ./make_image.sh                  (no options: interactive menu; your choices
                                            are kept in {CONFIG_FILE})

    Without -i a new image is created from the prompt. With -i the given image is
    modified as the prompt says; the original file is never changed.

      -i, --image FILE        Reference image to modify (JPEG, PNG, WebP or GIF)
      -t, --type IMG_TYPE     Image type: jpg | gif | webp | png (default: {DEFAULT_TYPE})
      -f, --framing HxW       Height x Width in pixels: 1024x1024, 420:420, 1080/916, etc.
                              (default: {DEFAULT_HEIGHT}x{DEFAULT_WIDTH}, or the shape of the reference image).
                              The model makes the nearest shape it can, which is then
                              cropped and scaled to exactly this size
      -m, --model MODEL       OpenRouter image model
                              (default: {DEFAULT_MODEL})
                              If the model can't do the job or rejects it, you can
                              pick another model or framing and try again. When not run
                              in a terminal: falls back to {FALLBACK_MODEL}

    Extras:
      -p, --prompt TEXT|FILE  What should appear in the image, or with -i, what should be
                              changed: either the text itself or the name of a text file
                              containing it. Has a generic default (a general clean-up)
                              when an image is given; required when there is no image.
      -g, --generate-prompt FILE
                              Have an AI text model expand a barebones description into
                              a full image prompt and write it to FILE. Makes no image.
                              The description comes from -p, or you are asked for it.
                              The menu's g always asks.
                              Give -i and -f too, so the prompt suits them.
      -T, --text-model MODEL  OpenRouter text model for -g (default: {TEXT_MODEL})
                              Falls back to {TEXT_FALLBACK}, also when an image is
                              given and MODEL can't read images
      -o, --output FILE       Output file (default: <image name>_<date>_<time>.<type> in
                              the current directory). An image extension here overrides -t
          --dry-run           Show what would be sent, without generating anything
      -h, --help              Show this help

    Requires OPENROUTER_API_KEY in the environment. Each image is billed to your account.

    Examples:
      ./make_image.sh -f 1080x916 -t jpg -p "A lighthouse in a storm, oil painting"
      ./make_image.sh -i photo.jpg -p "Make it winter, with snow on the roofs"

      ./make_image.sh -i photo.jpg -p "Make it winter" -g winter.txt
      ./make_image.sh -i photo.jpg -p winter.txt

    TXT;

    /** Menu entries: setting => [label, hint shown when changing it]. */
    const MENU = [
        'image'           => ['Image to modify (-i)', 'JPEG, PNG, WebP or GIF file; none = create a new image'],
        'type'            => ['Image type (-t)', 'jpg, gif, webp or png'],
        'framing'         => ['Height x Width (-f)', 'pixels, height first, e.g. 1024x1024 or 1080x916'],
        'model'           => ['Image model (-m)', 'OpenRouter provider/model'],
        'prompt'          => ['Prompt (-p)', 'the text itself, or the name of a text file'],
        'generate-prompt' => ['Prompt file to write (-g)', 'new file for the AI-written prompt'],
        'text-model'      => ['Text model for -g (-T)', 'OpenRouter provider/model; falls back to ' . self::TEXT_FALLBACK],
        'output'          => ['Output file (-o)', 'new image file'],
    ];

    public function help(): string
    {
        return preg_replace_callback('/\{([A-Z_]+)\}/', fn ($m) => (string) constant("self::$m[1]"), self::HELP);
    }

    public function fail(string $msg): never
    {
        fwrite(STDERR, "Error: $msg\n");
        exit(1);
    }

    public function say(string $msg): void
    {
        fwrite(STDERR, $msg . "\n");
    }

    public function parseArgs(array $args): array
    {
        $short = ['i' => 'image', 't' => 'type', 'f' => 'framing', 'm' => 'model',
                  'p' => 'prompt', 'o' => 'output', 'h' => 'help', 'g' => 'generate-prompt', 'T' => 'text-model'];
        $flags = ['dry-run', 'help'];
        $opt = self::DEFAULTS + ['dry-run' => false, 'help' => false];

        while ($args) {
            $arg = array_shift($args);
            $value = null;
            if (preg_match('/^--([a-z-]+)(?:=(.*))?$/s', $arg, $m)) {
                $name = $m[1];
                $value = $m[2] ?? null;
            } elseif (preg_match('/^-([a-zA-Z])$/', $arg, $m)) {
                $name = $short[$m[1]] ?? '';
            } else {
                $this->fail("unexpected argument '$arg'. See --help.");
            }
            if (!array_key_exists($name, $opt)) {
                $this->fail("unknown option '$arg'. See --help.");
            }
            if (in_array($name, $flags, true)) {
                if ($value !== null) {
                    $this->fail("--$name does not take a value.");
                }
                $opt[$name] = true;
                continue;
            }
            $value ??= array_shift($args);
            if ($value === null || trim($value) === '') {
                $this->fail("--$name needs a value.");
            }
            if ($name === 'generate-prompt' && $value[0] === '-') {
                $this->fail("--$name needs a filename, not '$value'.");
            }
            $opt[$name] = $value;
        }
        return $opt;
    }

    /** The -p value is either the prompt itself or the name of a file holding it. */
    public function readPrompt(string $value): string
    {
        if (is_file($value)) {
            $text = file_get_contents($value);
            if ($text === false) {
                throw new UsageError("cannot read prompt file '$value'.");
            }
            $text = trim(preg_replace('/^\xEF\xBB\xBF/', '', $text));
            if ($text === '') {
                throw new UsageError("prompt file '$value' is empty.");
            }
            if (!mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
                throw new UsageError("prompt file '$value' is not a UTF-8 text file.");
            }
            $this->say("Prompt file: $value");
            return $text;
        }
        // A mistyped filename must not be sent, and billed, as if it were the prompt.
        if (preg_match('/\.(txt|text|md|prompt)$/i', $value)) {
            throw new UsageError("prompt file '$value' not found.");
        }
        return $value;
    }

    public function askDescription(bool $edit): string
    {
        fwrite(STDERR, 'Describe the ' . ($edit ? 'change to the image' : 'image') . " in a few words, then press Enter:\n> ");
        $text = trim((string) fgets(STDIN));
        if ($text === '') {
            throw new UsageError('no description given.');
        }
        return $text;
    }

    public function checkNewFile(string $file): void
    {
        if (file_exists($file)) {
            throw new UsageError("'$file' already exists.");
        }
        $dir = dirname($file);
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new UsageError("output directory '$dir' does not exist or is not writable.");
        }
    }

    /** Checks one setting and returns it in its standard form. */
    public function checkValue(string $name, string $value): string
    {
        $lower = strtolower(trim($value));
        switch ($name) {
            case 'type':
                $type = ltrim($lower, '.');
                $type = $type === 'jpeg' ? 'jpg' : $type;
                if (!in_array($type, self::TYPES, true)) {
                    throw new UsageError("invalid type '$value' (use " . implode(', ', self::TYPES) . ').');
                }
                return $type;
            case 'framing':
                if (!preg_match('#^(\d{1,5})\s*[x×:/]\s*(\d{1,5})$#u', $lower, $m)) {
                    throw new UsageError("invalid framing '$value' (Height x Width in pixels, e.g. 1024x1024).");
                }
                [$h, $w] = [(int) $m[1], (int) $m[2]];
                if (min($h, $w) < self::MIN_SIDE || max($h, $w) > self::MAX_SIDE) {
                    throw new UsageError("invalid framing '$value': it is Height x Width in pixels, not a ratio; each must be "
                        . self::MIN_SIDE . ' to ' . self::MAX_SIDE . '.');
                }
                return "{$h}x{$w}";
            case 'model':
            case 'text-model':
                if (!preg_match('#^[\w.-]+/[\w.:-]+$#', $value)) {
                    throw new UsageError("invalid model '$value' (expected provider/model).");
                }
                break;
            case 'image':
                if (!is_file($value) || !is_readable($value)) {
                    throw new UsageError("cannot read image '$value'.");
                }
                break;
        }
        return $value;
    }

    public function validate(array $opt): array
    {
        foreach ($opt as $name => $value) {
            if (is_string($value)) {
                $opt[$name] = $this->checkValue($name, $value);
            }
        }
        if ($opt['prompt'] !== null) {
            $opt['prompt'] = $this->readPrompt($opt['prompt']);
        }
        if ($opt['generate-prompt'] !== null) {
            $this->checkNewFile($opt['generate-prompt']);
            $opt['prompt'] ??= $this->askDescription($opt['image'] !== null);
            return $opt;
        }
        if ($opt['image'] === null && $opt['prompt'] === null) {
            throw new UsageError('give at least --image or --prompt. See --help.');
        }
        $opt['prompt'] ??= self::PROMPT_IMAGE;

        if ($opt['output'] === null) {
            $base = $opt['image'] === null ? 'image' : pathinfo($opt['image'], PATHINFO_FILENAME);
            $opt['output'] = $base . date('_Ymd_His') . '.' . $opt['type'];
        }
        $ext = strtolower(pathinfo($opt['output'], PATHINFO_EXTENSION));
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        if (!in_array($ext, self::TYPES, true)) {
            $opt['output'] .= '.' . $opt['type'];
        } elseif ($ext !== $opt['type']) {
            $this->say("Note: writing a $ext file, as the output filename says, not {$opt['type']}.");
            $opt['type'] = $ext;
        }
        $this->checkNewFile($opt['output']);
        return $opt;
    }

    /**
     * The reference image, upright and downsized, as [data URL, height, width].
     * Re-encoding also drops EXIF data such as GPS. Transparency is kept.
     */
    public function referenceImage(string $file): array
    {
        $img = @imagecreatefromstring((string) file_get_contents($file));
        if ($img === false) {
            throw new UsageError("'$file' is not a supported image (JPEG, PNG, WebP or GIF).");
        }
        $jpeg = (@getimagesize($file)[2] ?? 0) === IMAGETYPE_JPEG;
        $exif = $jpeg && function_exists('exif_read_data') ? @exif_read_data($file) : false;
        $orientation = (int) ($exif['Orientation'] ?? 1);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($img, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $img = imagerotate($img, $angle, 0);
        }

        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1, self::MAX_IMAGE_SIDE / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $canvas = $this->canvas($nw, $nh, $jpeg);
        imagecopyresampled($canvas, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        $jpeg ? imagejpeg($canvas, null, 92) : imagepng($canvas);
        return ['data:image/' . ($jpeg ? 'jpeg' : 'png') . ';base64,' . base64_encode((string) ob_get_clean()), $nh, $nw];
    }

    /** An empty image: white, or fully transparent. */
    public function canvas(int $w, int $h, bool $opaque): GdImage
    {
        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, $opaque);
        imagesavealpha($canvas, !$opaque);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, $opaque ? 0 : 127));
        return $canvas;
    }

    public function apiBase(): string
    {
        return rtrim(getenv('OPENROUTER_API_BASE') ?: 'https://openrouter.ai/api/v1', '/');
    }

    /**
     * HTTP request. The API key is only ever sent to the API's own host.
     * Returns [status, body, curl error]; status 0 means no response.
     */
    public function http(string $url, ?array $json = null, int $timeout = 180): array
    {
        $headers = [];
        if (parse_url($url, PHP_URL_HOST) === parse_url($this->apiBase(), PHP_URL_HOST)) {
            $headers[] = 'Authorization: Bearer ' . getenv('OPENROUTER_API_KEY');
        }
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT        => $timeout,
        ];
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $options[CURLOPT_POSTFIELDS] = json_encode($json, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, $options + [CURLOPT_HTTPHEADER => $headers]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = $error === '' ? curl_getinfo($ch, CURLINFO_RESPONSE_CODE) : 0;
        return [$status, is_string($body) ? $body : '', $error];
    }

    public function errorText(array $data, string $default): string
    {
        $e = $data['error'] ?? null;
        $text = is_string($e) ? $e : (string) ($e['message'] ?? $default);
        return preg_replace('/^(HTTP \d+: )+/', '', $text);     // callers add the status themselves
    }

    /** Supported settings by model id; empty if the list is unavailable. */
    public function modelList(): array
    {
        [$status, $body] = $this->http($this->apiBase() . '/images/models');
        $data = json_decode($body, true);
        return $status === 200 ? array_column($data['data'] ?? [], null, 'id') : [];
    }

    /** Why a model can't do this job, or null if it can (or if its abilities are unknown). */
    public function modelProblem(string $model, array $opt, array $models): ?string
    {
        if (!$models) {
            return null;
        }
        $info = $models[$model] ?? null;
        if ($info === null) {
            return 'not an OpenRouter image model';
        }
        $can = $info['supported_parameters'] ?? [];
        if ($opt['image'] !== null && ($can['input_references']['max'] ?? 0) < 1) {
            return 'cannot modify images, only create new ones';
        }
        if ($opt['image'] === null && ($can['input_references']['min'] ?? 0) > 0) {
            return 'only modifies images: give it one with -i';
        }
        if (($can['output_format']['values'] ?? null) === ['svg']) {
            return 'makes only SVG drawings, which this script does not support';
        }
        return null;
    }

    /**
     * The model's aspect ratio nearest to the wanted size, and its smallest resolution
     * tier that covers it, as request fields. fitImage() does the rest.
     */
    public function planSize(int $h, int $w, ?array $info): array
    {
        $can = $info['supported_parameters'] ?? [];
        $ratios = $info === null ? self::RATIOS : ($can['aspect_ratio']['values'] ?? []);
        $tiers = $info === null ? self::TIERS : ($can['resolution']['values'] ?? []);
        $plan = [];
        $area = $w * $h;
        $best = INF;
        foreach ($ratios as $name) {
            if (!preg_match('/^([\d.]+):([\d.]+)$/', $name, $m)) {
                continue;       // "auto"
            }
            $ratio = $m[1] / $m[2];
            $distance = abs(log($ratio * $h / $w));
            if ($distance < $best) {
                $best = $distance;
                $plan['aspect_ratio'] = $name;
                $area = max($w, $h * $ratio) * max($h, $w / $ratio);
            }
        }
        // A tier is the side of a square with the same number of pixels: 1K = 1024 x 1024.
        $side = fn (string $tier) => (float) $tier * (str_ends_with($tier, 'K') ? 1024 : 1);
        usort($tiers, fn ($a, $b) => $side($a) <=> $side($b));
        foreach ($tiers as $tier) {
            $plan['resolution'] = $tier;
            if ($side($tier) ** 2 >= $area * 0.98) {
                break;
            }
        }
        return $plan;
    }

    /** Runs one job. Returns [image bytes, null], or [null, reason] if another attempt may be made. */
    public function generate(array $payload): array
    {
        $this->say('  Request sent. Waiting for the image ...');
        $start = time();
        [$status, $body, $error] = $this->http($this->apiBase() . '/images', $payload, self::IMAGE_TIMEOUT);
        $data = json_decode($body, true);
        $data = is_array($data) ? $data : [];
        if ($status === 0) {
            $this->fail("no response to the request ($error). It may still have been accepted and billed; "
                . 'check https://openrouter.ai/activity before retrying.');
        }
        if ($status === 401 || $status === 402) {
            throw new UsageError("HTTP $status: " . $this->errorText($data, 'check your API key and credit'));
        }
        if ($status >= 300 || isset($data['error'])) {
            return [null, "HTTP $status: " . $this->errorText($data, substr($body, 0, 300))];
        }
        if (isset($data['usage']['cost'])) {
            $this->say(sprintf('  Cost: $%.4f', $data['usage']['cost']));
        }
        $bytes = base64_decode((string) ($data['data'][0]['b64_json'] ?? ''), true);
        if (!$bytes) {
            return [null, 'the answer contained no image'];
        }
        $this->say(sprintf('  Received after %d seconds.', time() - $start));
        return [$bytes, null];
    }

    /**
     * Crops and scales the model's image to the wanted size and writes it in the wanted type.
     * With $shapeOnly it is not enlarged: only the proportions have to match.
     */
    public function fitImage(string $bytes, array $opt, int $h, int $w, bool $shapeOnly): void
    {
        $file = $opt['output'];
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            $this->saveRaw($bytes, $file, 'the image is in a format PHP cannot read');
        }
        [$gw, $gh] = [imagesx($img), imagesy($img)];
        $scale = max($w / $gw, $h / $gh);
        if ($shapeOnly && $scale > 1) {
            [$w, $h] = [max(1, (int) round($w / $scale)), max(1, (int) round($h / $scale))];
            $scale = max($w / $gw, $h / $gh);
        }
        [$sw, $sh] = [min($gw, (int) round($w / $scale)), min($gh, (int) round($h / $scale))];
        if ($scale > 1.02) {
            $this->say(sprintf('  Note: the model made %d x %d (H x W); enlarged %.1f times to fit.', $gh, $gw, $scale));
        }
        $lost = 1 - ($sw * $sh) / ($gw * $gh);
        if ($lost > 0.1) {
            $this->say(sprintf('  Note: %d%% of the image was cropped off to fit the framing.', round($lost * 100)));
        }

        $canvas = $this->canvas($w, $h, $opt['type'] === 'jpg');
        imagecopyresampled($canvas, $img, 0, 0, intdiv($gw - $sw, 2), intdiv($gh - $sh, 2), $w, $h, $sw, $sh);
        $part = $file . '.part';
        $saved = match ($opt['type']) {
            'jpg'  => imagejpeg($canvas, $part, 92),
            'png'  => imagepng($canvas, $part),
            'webp' => imagewebp($canvas, $part, 92),
            'gif'  => imagegif($canvas, $part),
        };
        if (!$saved || !rename($part, $file)) {
            $this->saveRaw($bytes, $file, "could not write '$file'");
        }
        $this->say("Done: $h x $w pixels (H x W), {$opt['type']}.");
    }

    /** Last resort, so that an image that was paid for is not lost. */
    public function saveRaw(string $bytes, string $file, string $reason): never
    {
        $raw = is_writable(dirname($file)) ? "$file.raw" : (string) tempnam(sys_get_temp_dir(), 'make_image_');
        $this->fail($reason . (file_put_contents($raw, $bytes) === false ? '.' : "; the image as received is in '$raw'."));
    }

    /** Prints a request as JSON, with image data shortened. */
    public function showRequest(array $request): void
    {
        array_walk_recursive($request, function (&$v, $k) {
            $v = $k === 'url' ? substr($v, 0, 40) . '... (' . strlen($v) . ' bytes)' : $v;
        });
        echo json_encode($request, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    }

    /** The parts of a generated prompt: key => [label in the prompt file, what the text model should write]. */
    public function promptFields(bool $edit): array
    {
        return $edit ? self::PROMPT_FIELDS_EDIT : self::PROMPT_FIELDS_NEW;
    }

    /** Chat request asking a text model to expand the description into a full prompt. */
    public function promptRequest(array $opt): array
    {
        $edit = $opt['image'] !== null;
        $fields = array_map(fn ($f) => ['type' => 'string', 'description' => $f[1]], $this->promptFields($edit));
        $system = $edit ? self::PROMPT_REQ_EDIT : self::PROMPT_REQ_NEW;
        [$url, $h, $w] = $edit ? $this->referenceImage($opt['image']) : [null, self::DEFAULT_HEIGHT, self::DEFAULT_WIDTH];
        if ($opt['framing'] !== null) {
            [$h, $w] = explode('x', $opt['framing']);
        }
        $content = [['type' => 'text', 'text' => "Description: {$opt['prompt']}\n\nImage size: $w pixels wide, $h pixels high"]];
        if ($edit) {
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => $url]];
        }
        return [
            'messages'        => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $content]],
            'max_tokens'      => 16000,
            'reasoning'       => ['effort' => 'low'],
            'response_format' => ['type' => 'json_schema', 'json_schema' => [
                'name' => 'image_prompt', 'strict' => true, 'schema' => ['type' => 'object', 'properties' => $fields,
                    'required' => array_keys($fields), 'additionalProperties' => false]]],
        ];
    }

    /** Lays the text model's answer out as a prompt file; null if the answer is incomplete. */
    public function formatPrompt(array $answer, bool $edit): ?string
    {
        $blocks = [];
        foreach ($this->promptFields($edit) as $key => [$label]) {
            $text = is_string($answer[$key] ?? null) ? trim($answer[$key]) : '';
            if ($text !== '') {
                $blocks[] = "$label: $text";
            } elseif (in_array($key, ['change', 'scene', 'subjects'], true)) {
                return null;
            }
        }
        return implode("\n\n", $blocks) . "\n";
    }

    /** The command that makes an image from the new prompt file with the same settings. */
    public function imageCommand(array $opt): string
    {
        $cmd = './make_image.sh';
        foreach (['image' => '-i', 'type' => '-t', 'framing' => '-f', 'model' => '-m',
                  'output' => '-o', 'generate-prompt' => '-p'] as $key => $flag) {
            $value = $opt[$key];
            if ($value !== null && $value !== self::DEFAULTS[$key]) {
                $cmd .= " $flag " . (preg_match('#^[\w./:-]+$#', $value) ? $value : escapeshellarg($value));
            }
        }
        return $cmd;
    }

    /** The text models to try, in order, without any known to be unable to read a given image. */
    public function textModels(array $opt): array
    {
        $models = array_values(array_unique([$opt['text-model'], self::TEXT_FALLBACK]));
        if ($opt['image'] === null) {
            return $models;
        }
        [$status, $body] = $this->http($this->apiBase() . '/models');
        $list = $status === 200 ? array_column(json_decode($body, true)['data'] ?? [], null, 'id') : [];
        return array_values(array_filter($models, function (string $model) use ($list) {
            $inputs = $list[$model]['architecture']['input_modalities'] ?? null;
            if ($inputs === null || in_array('image', $inputs, true)) {
                return true;
            }
            $this->say("Skipping $model: it can't read images.");
            return false;
        }));
    }

    public function generatePrompt(array $opt): void
    {
        $request = $this->promptRequest($opt);
        $models = $this->textModels($opt);
        if ($opt['dry-run']) {
            $this->showRequest(['model' => $models[0] ?? self::TEXT_FALLBACK] + $request);
            $this->say("Dry run: nothing was sent. Prompt file would be {$opt['generate-prompt']}");
            return;
        }
        foreach ($models as $model) {
            $this->say("Writing the prompt with $model ...");
            [$status, $body, $error] = $this->http($this->apiBase() . '/chat/completions', ['model' => $model] + $request, 300);
            $data = json_decode($body, true) ?? [];
            if ($status === 401 || $status === 402) {
                throw new UsageError("HTTP $status: " . $this->errorText($data, 'check your API key and credit'));
            }
            if ($status !== 200 || isset($data['error'])) {
                $this->say("  Failed: HTTP $status: " . $this->errorText($data, $error ?: substr($body, 0, 300)));
                continue;
            }
            // Some models wrap the JSON in a code fence or a remark.
            $content = (string) ($data['choices'][0]['message']['content'] ?? '');
            $answer = preg_match('/\{.*\}/s', $content, $m) ? json_decode($m[0], true) : null;
            $text = is_array($answer) ? $this->formatPrompt($answer, $opt['image'] !== null) : null;
            if ($text === null) {
                $this->say('  Failed: incomplete answer (' . ($data['choices'][0]['finish_reason'] ?? 'unknown reason') . ')');
                continue;
            }
            if (isset($data['usage']['cost'])) {
                $this->say(sprintf('  Cost: $%.4f', $data['usage']['cost']));
            }
            if (file_put_contents($opt['generate-prompt'], $text) === false) {
                throw new UsageError("could not write '{$opt['generate-prompt']}'. The prompt was:\n\n$text");
            }
            $this->say("\n$text\nNo image was made. Edit the file if you like, then run:\n  " . $this->imageCommand($opt) . "\n");
            echo $opt['generate-prompt'], "\n";
            return;
        }
        throw new UsageError('no prompt was generated.');
    }

    /** Whether there is someone at the terminal to answer questions. */
    public function canAsk(): bool
    {
        return extension_loaded('readline') && stream_isatty(STDIN) && stream_isatty(STDOUT);
    }

    /** Lets the user pick from a numbered list, or type a value. Null if nothing valid was given. */
    public function pick(string $name, array $values, array $notes = []): ?string
    {
        foreach ($values as $i => $value) {
            $this->say(rtrim(sprintf('  %2d) %-34s %s', $i + 1, $value, $notes[$value] ?? '')));
        }
        $answer = $this->ask(ucfirst($name) . ($values ? ' (number or value' : ' (value') . ', Enter = go back): ');
        if ($answer === null || $answer === '') {
            return null;
        }
        if ($values && ctype_digit($answer)) {
            if (!isset($values[(int) $answer - 1])) {
                $this->say("There is no number $answer in the list.");
                return null;
            }
            return $values[(int) $answer - 1];
        }
        try {
            return $this->checkValue($name, $answer);
        } catch (UsageError $e) {
            $this->say('Error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * After a failed attempt: asks what to change. $retry tells whether the same request may be
     * tried again. $rejected holds the models that rejected it, as keys.
     * Returns [setting, new value], ['', ''] to retry, or null to stop.
     */
    public function askChange(array $opt, bool $retry, array $models, array $rejected): ?array
    {
        $choices = ['m' => 'model', 'f' => 'framing'];
        while (true) {
            $this->say("\nWhat would you like to do?");
            foreach ($choices as $key => $name) {
                $this->say("  $key) Change the $name (now " . ($opt[$name] ?? 'automatic') . ')');
            }
            if ($retry) {
                $this->say('  t) Try the same again');
            }
            $this->say('  q) Stop');
            $choice = strtolower($this->ask('Your choice: ') ?? 'q');
            if ($choice === 'q') {
                return null;
            }
            if ($choice === 't' && $retry) {
                return ['', ''];
            }
            $name = $choices[$choice] ?? null;
            if ($name === null) {
                $this->say('Please enter one of the letters shown.');
                continue;
            }
            $values = $notes = [];
            if ($name === 'model') {
                foreach ($models as $id => $model) {
                    if ($id !== $opt['model'] && $this->modelProblem($id, $opt, $models) === null) {
                        $values[] = $id;
                        $notes[$id] = implode(', ', $model['supported_parameters']['resolution']['values'] ?? [])
                            . (isset($rejected[$id]) ? '  [already rejected this]' : '');
                    }
                }
                sort($values);
            } else {
                $this->say('Height x Width in pixels, e.g. 1024x1024.');
            }
            $value = $this->pick($name, $values, $notes);
            if ($value !== null) {
                return [$name, $value];
            }
        }
    }

    /**
     * Creates an image, or modifies the reference image.
     * $onChange(setting, value) is called for each setting the user changes after a failure.
     */
    public function makeImage(array $opt, ?callable $onChange = null): void
    {
        $edit = $opt['image'] !== null;
        [$url, $autoH, $autoW] = $edit ? $this->referenceImage($opt['image'])
            : [null, self::DEFAULT_HEIGHT, self::DEFAULT_WIDTH];
        $models = $this->modelList();
        $rejected = [];
        while (true) {
            [$h, $w] = $opt['framing'] === null ? [$autoH, $autoW] : array_map('intval', explode('x', $opt['framing']));
            $this->say(($edit ? "Modifying {$opt['image']}" : 'Creating a new image') . " with {$opt['model']}, $h x $w (H x W)");
            $problem = $this->modelProblem($opt['model'], $opt, $models);
            if ($problem !== null) {
                $this->say("  Not sent: $problem");
            } else {
                $info = $models[$opt['model']] ?? null;
                $request = ['model' => $opt['model'], 'prompt' => $opt['prompt']] + $this->planSize($h, $w, $info);
                if (!in_array('text', $info['architecture']['input_modalities'] ?? ['text'], true)) {
                    unset($request['prompt']);      // single-purpose tools such as background removal
                    $this->say('  Note: this model takes no prompt, so yours is not used.');
                }
                // PNG loses nothing; fitImage() converts it to the wanted type.
                if (in_array('png', $info['supported_parameters']['output_format']['values'] ?? [], true)) {
                    $request['output_format'] = 'png';
                }
                if ($edit) {
                    $request['input_references'] = [['type' => 'image_url', 'image_url' => ['url' => $url]]];
                }
                if ($opt['dry-run']) {
                    $this->showRequest($request);
                    $this->say("Dry run: nothing was generated. Output would be {$opt['output']}");
                    return;
                }
                [$bytes, $reason] = $this->generate($request);
                if ($bytes !== null) {
                    break;
                }
                $this->say("  Failed: $reason");
                $rejected[$opt['model']] = true;
            }

            if ($this->canAsk()) {
                $change = $this->askChange($opt, $problem === null, $models, $rejected);
                if ($change === null) {
                    throw new UsageError('no image was generated.');
                }
                [$name, $value] = $change;
                if ($name !== '') {
                    $opt[$name] = $value;
                    if ($onChange) {
                        $onChange($name, $value);
                    }
                }
            } elseif ($opt['model'] !== self::FALLBACK_MODEL) {
                $opt['model'] = self::FALLBACK_MODEL;
            } else {
                throw new UsageError('no image was generated.');
            }
        }
        $this->fitImage($bytes, $opt, $h, $w, $edit && $opt['framing'] === null);
        echo $opt['output'], "\n";
    }

    public function requireKey(array $opt): void
    {
        if (!$opt['dry-run'] && !getenv('OPENROUTER_API_KEY')) {
            throw new UsageError('OPENROUTER_API_KEY is not set.');
        }
    }

    // ---------------------------------------------------------------- interactive mode

    /** One line of input, or null at end of input (Ctrl-D). */
    public function ask(string $question): ?string
    {
        $line = readline($question);
        return $line === false ? null : trim($line);
    }

    public function loadConfig(): array
    {
        if (!file_exists(self::CONFIG_FILE)) {
            return self::DEFAULTS;
        }
        $saved = json_decode((string) file_get_contents(self::CONFIG_FILE), true);
        unset($saved['resolution']);        // dropped setting, still present in older files
        // Never take over, and later overwrite, a config.json that belongs to something else.
        if (!is_array($saved) || array_diff_key($saved, self::DEFAULTS)) {
            $this->fail(self::CONFIG_FILE . ' in this directory is damaged or was not made by this script. Move or fix it first.');
        }
        foreach ($saved as $name => $value) {
            if (is_array($value) || is_bool($value)) {
                $this->fail(self::CONFIG_FILE . " has an invalid value for '$name'.");
            }
            $saved[$name] = $value === null ? self::DEFAULTS[$name] : (string) $value;
        }
        return array_replace(self::DEFAULTS, $saved);
    }

    public function saveConfig(array $config): void
    {
        $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            | JSON_INVALID_UTF8_SUBSTITUTE);
        if (file_put_contents(self::CONFIG_FILE, $json . "\n") === false) {
            $this->fail('cannot write ' . self::CONFIG_FILE . ' in the current directory.');
        }
    }

    public function showMenu(array $config): void
    {
        $empty = ['image' => '(none: create a new image)', 
                  'framing' => '(automatic)', 
                  'prompt' => '(none)', 
                  'generate-prompt' => '(none)', 
                  'output' => '(automatic)'
        ];
        echo "\n=== Make an image === (settings are saved in ", self::CONFIG_FILE, ")\n\n";
        $n = 0;
        foreach (self::MENU as $name => [$label]) {
            $value = $config[$name] ?? $empty[$name];
            printf("  %2d) %-27s %s\n", ++$n, $label, mb_strimwidth($value, 0, 60, '...'));
        }
        echo <<<'TXT'

       g) Generate the prompt file from a short description (makes no image)
       d) Dry run: show what would be sent for the image
       m) Make the image (billed to your OpenRouter account)
       x) Reset all settings
       h) Help
       q) Quit


    TXT;
    }

    /** Asks for a new value for one setting and returns the updated settings. */
    public function changeSetting(array $config, string $name): array
    {
        [$label, $hint] = self::MENU[$name];
        echo "$label: $hint\n";
        $answer = $this->ask('New value (Enter = keep, - = default): ');
        if ($answer === null || $answer === '') {
            return $config;
        }
        if ($answer === '-') {
            $config[$name] = self::DEFAULTS[$name];
            return $config;
        }
        $answer = $this->checkValue($name, $answer);
        if ($name === 'prompt') {
            $this->readPrompt($answer);
        } elseif ($name === 'generate-prompt' || $name === 'output') {
            $this->checkNewFile($answer);
        }
        $config[$name] = $answer;
        return $config;
    }

    /**
     * Asks for the barebones description the text model expands. Enter reuses the saved
     * prompt if that is plain text; a prompt file is likely finished, so it is not offered.
     */
    public function menuDescription(?string $saved, bool $edit): string
    {
        $reuse = $saved !== null && !is_file($saved) && !preg_match('/\.(txt|text|md|prompt)$/i', $saved);
        echo 'Describe the ', $edit ? 'change to the image' : 'image', " in a few words; the text model turns this into a full prompt.\n";
        if ($reuse) {
            echo 'Enter = use the current prompt: ', mb_strimwidth($saved, 0, 60, '...'), "\n";
        }
        $answer = $this->ask('Description: ');
        if ($answer === '' && $reuse) {
            return $saved;
        }
        if ($answer === null || $answer === '') {
            throw new UsageError('no description given.');
        }
        readline_add_history($answer);      // Up arrow brings it back if the request fails
        return $answer;
    }

    /** Writes the prompt file from a description, which is asked for every time. */
    public function menuGenerate(array $config): array
    {
        if ($config['generate-prompt'] === null) {
            $config = $this->changeSetting($config, 'generate-prompt');
            $this->saveConfig($config);
        }
        if ($config['generate-prompt'] === null) {
            throw new UsageError('a prompt file to write is needed.');
        }
        $this->checkNewFile($config['generate-prompt']);
        // The description is only the seed: the saved prompt stays as it is.
        $opt = $this->validate(['prompt' => $this->menuDescription($config['prompt'], $config['image'] !== null), 'dry-run' => false] + $config);
        $this->requireKey($opt);
        $this->generatePrompt($opt);
        $file = $config['generate-prompt'];
        $config['generate-prompt'] = null;
        if (strtolower($this->ask("Use '$file' as the prompt for the image? [Y/n] ") ?? 'n') !== 'n') {
            $config['prompt'] = $file;
        }
        return $config;
    }

    public function interactive(): void
    {
        extension_loaded('readline') || $this->fail('the PHP readline extension is required for the menu. See --help.');
        $config = $this->loadConfig();
        $names = array_keys(self::MENU);
        while (true) {
            $this->showMenu($config);
            $choice = $this->ask('Your choice: ');
            if ($choice === null) {
                echo "\n";
                return;
            }
            $choice = strtolower($choice);
            try {
                if (ctype_digit($choice) && isset($names[(int) $choice - 1])) {
                    $config = $this->changeSetting($config, $names[(int) $choice - 1]);
                    $this->saveConfig($config);
                    continue;
                }
                switch ($choice) {
                    case 'g':
                        $config = $this->menuGenerate($config);
                        $this->saveConfig($config);
                        break;
                    case 'd':
                    case 'm':
                        // A prompt file still to be written has no bearing on the image.
                        $opt = $this->validate(['generate-prompt' => null, 'dry-run' => $choice === 'd'] + $config);
                        $this->requireKey($opt);
                        $this->makeImage($opt, function (string $name, string $value) use (&$config): void {
                            $config[$name] = $value;
                            $this->saveConfig($config);
                        });
                        if ($choice === 'm') {
                            return;
                        }
                        break;
                    case 'x':
                        $config = self::DEFAULTS;
                        $this->saveConfig($config);
                        break;
                    case 'h':
                        echo "\n", $this->help();
                        break;
                    case 'q':
                        return;
                    default:
                        $this->say("Please enter one of the numbers or letters in the menu.");
                }
            } catch (UsageError $e) {
                $this->say('Error: ' . $e->getMessage());
            }
        }
    }
};

// ---------------------------------------------------------------- main

$opt = $class->parseArgs(array_slice($argv, 1));
if ($opt['help']) {
    echo $class->help();
    exit(0);
}
foreach (['curl', 'gd'] as $ext) {
    extension_loaded($ext) || $class->fail("the PHP $ext extension is required.");
}
if ($argc === 1) {
    $class->interactive();
    exit(0);
}
try {
    $opt = $class->validate($opt);
    $class->requireKey($opt);
    $opt['generate-prompt'] !== null ? $class->generatePrompt($opt) : $class->makeImage($opt);
} catch (UsageError $e) {
    $class->fail($e->getMessage());
}
