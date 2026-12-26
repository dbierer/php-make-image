# Make Image Usage Guide

## Usage

```bash
php make_image.php [options]   # any options, in any order
php make_image.php             # no options: interactive menu; your choices are kept in make_image.json
```

Without `-i` a new image is created from the prompt. With `-i` the given image is modified as the prompt says; the original file is never changed.

**IMPORTANT:** requires `OPENROUTER_API_KEY` in the environment. Each image is billed to your account.

## Options

| Option | Description |
| --- | --- |
| `-i`, `--image FILE` | Reference image to modify (JPEG, PNG, WebP or GIF) |
| `-t`, `--type IMG_TYPE` | Image type: `jpg`, `gif`, `webp` or `png` (default: `png`) |
| `-f`, `--framing HxW` | Height x Width in pixels: `1024x1024`, `420:420`, `1080/916`, etc. (default: `1024x1024`, or the shape of the reference image).<br>The model makes the nearest shape it can, which is then cropped and scaled to exactly this size. |
| `-m`, `--model MODEL` | OpenRouter image model (default: `bytedance-seed/seedream-5-0-flash`).<br>If the model can't do the job or rejects it, you can pick another model or framing and try again. When not run in a terminal: falls back to `bytedance-seed/seedream-5-5`. |

## Extras

| Option | Description |
| --- | --- |
| `-p`, `--prompt TEXT\|FILE` | What should appear in the image, or with `-i`, what should be changed: either the text itself or the name of a text file containing it.<br>Has a generic default (a general clean-up) when an image is given; required when there is no image. |
| `-g`, `--generate-prompt FILE` | Have an AI text model expand a barebones description into a full image prompt and write it to `FILE`. Makes no image.<br>The description comes from `-p`, or you are asked for it. The menu's `g` always asks.<br>Give `-i` and `-f` too, so the prompt suits them. |
| `-T`, `--text-model MODEL` | OpenRouter text model for `-g` (default: `z-ai/glm-5.3:free`).<br>Falls back to `qwen/qwen4-35b-a3b`, also when an image is given and `MODEL` can't read images. |
| `-o`, `--output FILE` | Output file (default: `<image name>_<date>_<time>.<type>` in the current directory).<br>An image extension here overrides `-t`. |
| `--dry-run` | Show what would be sent, without generating anything |
| `-h`, `--help` | Show the help |

## Examples

Create a new image, or modify an existing one:

```bash
php make_image.php -f 1080x916 -t jpg -p "A lighthouse in a storm, oil painting"
php make_image.php -i photo.jpg -p "Make it winter, with snow on the roofs"
```

Generate a detailed prompt file, then use it:

```bash
php make_image.php -i photo.jpg -p "Make it winter" -g winter.txt
php make_image.php -i photo.jpg -p winter.txt
```

## License

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 2 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston,
MA 02110-1301, USA.
