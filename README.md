# Make Image Usage Guide

Usage: php make_image.php [options]        (any options, in any order)
       php make_image.php                  (no options: interactive menu; your choices are kept in {CONFIG_FILE})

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
  -o, --output FILE       Output file (default: *image name*_*date*_*time*.*type* in
                          the current directory). An image extension here overrides -t
      --dry-run           Show what would be sent, without generating anything
  -h, --help              Show this help

Requires OPENROUTER_API_KEY in the environment. Each image is billed to your account.

Examples:
  ./make_image.sh -f 1080x916 -t jpg -p "A lighthouse in a storm, oil painting"
  ./make_image.sh -i photo.jpg -p "Make it winter, with snow on the roofs"

  ./make_image.sh -i photo.jpg -p "Make it winter" -g winter.txt
  ./make_image.sh -i photo.jpg -p winter.txt
