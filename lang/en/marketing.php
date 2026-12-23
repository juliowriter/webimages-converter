<?php

// Copy of the public, indexable pages (App\Support\Seo). Keep the three locales in the same shape.
return [
    'app_name' => 'Tayon WebImage',

    'nav' => [
        'home' => 'Image to WebP converter',
        'how' => 'How it works',
        'jpg' => 'JPG to WebP',
        'png' => 'PNG to WebP',
        'resize' => 'Resize images for websites',
        'crop' => 'Crop images online',
        'overlay' => 'Darken images for text',
    ],

    'meta' => [
        'home' => [
            'title' => 'Free Image to WebP Converter: Resize, Crop, Compress | Tayon',
            'description' => 'Convert JPG and PNG to WebP for free. Resize, crop, add dark overlays for text, create srcset sizes and download a ZIP. Batch upload, no sign-up needed.',
        ],
        'how' => [
            'title' => 'How WebImage Converts and Optimizes Images | Tayon',
            'description' => 'What happens to your images: orientation and colour fixes, crop, resize with sharpening, overlays, WebP encoding and automatic deletion after 1 or 24 hours.',
        ],
        'jpg' => [
            'title' => 'JPG to WebP Converter: Free, Batch and Online | Tayon',
            'description' => 'Convert JPG and JPEG photos to WebP online. Files are often 25–35% smaller with the same visual quality. Batch up to 50 images, resize and crop. Free.',
        ],
        'png' => [
            'title' => 'PNG to WebP Converter With Transparency | Tayon',
            'description' => 'Convert PNG to WebP and keep transparency. Choose lossy for photos or lossless for logos and screenshots. Free, batch upload, download as ZIP.',
        ],
        'resize' => [
            'title' => 'Resize Images for Your Website and Convert to WebP',
            'description' => 'Resize images to the width your website needs, fit them in a box or fill an exact size, and create srcset copies for responsive pages. Free and fast.',
        ],
        'crop' => [
            'title' => 'Crop Images Online: 1:1, 16:9, Open Graph and More',
            'description' => 'Crop images to square, 16:9, 4:5, Open Graph 1200×630 or any area you draw, then save them as light WebP files. Free online image cropper.',
        ],
        'overlay' => [
            'title' => 'Darken an Image for Text: Overlays and Gradients',
            'description' => 'Make text readable on photos: add a dark overlay, a bottom gradient, a text box or a spotlight, choose the colour and opacity, and export WebP.',
        ],
    ],

    'features_list' => [
        'Convert JPG, JPEG, PNG and WebP images to WebP',
        'Batch upload: up to 10 images as a guest, 50 with a free account',
        'Resize by width, height, percentage, fit in a box or fill an exact size',
        'Visual crop with presets: 1:1, 4:3, 16:9, 9:16, 4:5, Open Graph 1200×630, hero 1920×1080',
        'Overlays to make text readable: whole image, rectangle, square, rounded box, circle, ellipse, gradient and vignette, with colour, opacity, soft edges and invert',
        'Brightness, contrast, saturation, black and white, blur, rotate and flip',
        'Quality slider, lossless mode and a maximum file size target',
        'Extra widths for responsive images (srcset) and a ready-to-paste HTML snippet',
        'Removes EXIF and GPS metadata and converts colours to sRGB',
        'Download each file or everything as a ZIP',
        'Pick images from and save WebP files to your Tayon media library',
        'Files are deleted automatically after 1 hour (guests) or 24 hours (accounts)',
        'Free, no account needed. Available in English, Portuguese and Spanish',
    ],

    'lang_offer' => 'This page is also available in English',

    'common' => [
        'try' => 'Convert images now',
        'related' => 'More free tools',
        'faq_title' => 'Frequently asked questions',
        'read_more' => 'Read how the conversion works',
    ],

    'home' => [
        'h1' => 'Image to WebP converter',
        'lead' => 'Resize, crop and convert JPG and PNG to WebP for faster websites. Free, in batches, no account needed.',
        'how_title' => 'How to convert images to WebP',
        'steps' => [
            ['t' => 'Add your images', 'd' => 'Drop JPG, PNG or WebP files on the page, or pick them from your Tayon media library. You can add up to 10 images at once, or 50 with a free account.'],
            ['t' => 'Choose the settings', 'd' => 'Resize, crop to a format such as 16:9 or Open Graph, set the quality and add overlays so text reads well. Fine-tune any image in the visual editor.'],
            ['t' => 'Convert and download', 'd' => 'Press Convert to WebP. Download each file or a ZIP with all of them, copy the HTML for responsive images, or save them back to Tayon.'],
        ],
        'features_title' => 'Everything a web image needs',
        'features' => [
            ['i' => 'mdi-file-image-outline', 't' => 'Smaller files, same look', 'd' => 'WebP files are usually 25–35% smaller than JPG and much smaller than PNG, so pages load faster and score better in Core Web Vitals.'],
            ['i' => 'mdi-crop', 't' => 'Crop and resize', 'd' => 'Crop presets for social, blog and hero images, or draw the exact area. Resize by width, height, box or percentage, without enlarging small images.'],
            ['i' => 'mdi-layers-outline', 't' => 'Overlays for text', 'd' => 'Darken the whole image, a gradient at the bottom, a text box or everything around a spotlight. Pick any colour and opacity, with soft edges.'],
            ['i' => 'mdi-monitor-cellphone', 't' => 'Responsive sizes', 'd' => 'Create 480, 768, 1024 px and other widths in one go, with a ready-made img srcset snippet to paste in your site.'],
            ['i' => 'mdi-shield-lock-outline', 't' => 'Private by default', 'd' => 'GPS and camera data are removed, and files are deleted automatically after 1 hour for guests or 24 hours for accounts.'],
            ['i' => 'mdi-folder-image', 't' => 'Works with Tayon', 'd' => 'Connect your Tayon account to pick images from your media library, save the WebP files back to it and convert without an hourly limit.'],
        ],
        'fair_title' => 'Why WebP?',
        'fair_text' => 'Images are usually the heaviest part of a web page. WebP is supported by every modern browser and keeps photos and graphics sharp at a fraction of the size of JPG or PNG. Lighter images mean faster pages, better search rankings and less mobile data for your visitors.',
        'faq' => [
            ['q' => 'Is the WebP converter free?', 'a' => 'Yes. Tayon WebImage is free. Guests can convert up to 20 images per hour, accounts 50 per hour, and there is no hourly limit with a connected Tayon account.'],
            ['q' => 'How many images can I convert at once?', 'a' => 'Up to 10 images of 15 MB each per batch without an account, and up to 50 images of 25 MB each with a free account.'],
            ['q' => 'Will my images lose quality?', 'a' => 'At the default quality of 80 the difference is hard to see while the file is much smaller. You can raise the quality, or use lossless mode for logos, icons and screenshots.'],
            ['q' => 'Does it keep PNG transparency?', 'a' => 'Yes. Transparent areas stay transparent in the WebP file, and overlays are never painted over them.'],
            ['q' => 'How do I make text readable on a photo?', 'a' => 'Open the editor, choose Overlays and add “Darken all”, a bottom gradient, a text box or a spotlight. Set the colour and opacity, and drag the shape to where your text goes.'],
            ['q' => 'What happens to my files?', 'a' => 'They are processed on our server and deleted automatically after 1 hour for guests or 24 hours for accounts. Metadata such as GPS location is removed by default.'],
            ['q' => 'Do all browsers support WebP?', 'a' => 'Yes, all current versions of Chrome, Edge, Firefox, Safari (14 and later) and Opera, on desktop and mobile, display WebP images.'],
            ['q' => 'Can I save the images to my Tayon account?', 'a' => 'Yes. Connect your Tayon account with an Integration Key, then use “Save to Tayon” to put the WebP files in a folder of your media library. You can also pick images from the library to convert.'],
        ],
        'cta_title' => 'Ready to speed up your website?',
        'cta_text' => 'Drop your images at the top of this page. It takes less than a minute.',
    ],

    'how' => [
        'h1' => 'How WebImage converts your images',
        'intro' => 'A good web image is light, sharp and the right size. This page explains each step WebImage applies to your files, and what happens to them afterwards.',
        'sections' => [
            ['h' => '1. Reading and fixing the original', 'p' => [
                'Each image is checked before it is opened: only JPG, PNG and WebP files are accepted, up to 12,000 pixels per side and 50 megapixels.',
                'Photos taken with phones often carry a rotation flag instead of being rotated, so WebImage turns them the right way up. Colours stored in other profiles, such as Adobe RGB or CMYK, are converted to sRGB, the colour space browsers expect.',
            ]],
            ['h' => '2. Crop, rotate and resize', 'p' => [
                'The crop is applied first: a centred crop for presets such as 16:9 or Open Graph, or the exact area you drew in the editor. Then the image is resized with a high-quality Lanczos filter and lightly sharpened, because downscaling makes photos look soft.',
                'Small images are not enlarged unless you allow it, so nothing gets blurry by accident. In “Fit” mode you can fill the empty space with a colour or a blurred copy of the image.',
            ]],
            ['h' => '3. Adjustments and overlays', 'p' => [
                'Brightness, contrast, saturation, black and white and blur are applied next, and then the overlays, in the order you stacked them. Overlays are placed relative to the final picture, so they land in the same spot at any size.',
                'Each overlay has a colour, an opacity and an optional soft edge. Inverted shapes cover everything outside them, which is a quick way to highlight a person or a product.',
            ]],
            ['h' => '4. WebP encoding', 'p' => [
                'The picture is encoded with the slowest, most efficient WebP setting. With a maximum file size, WebImage searches for the highest quality that fits. Extra widths for srcset are made from the finished image, so every size looks the same.',
            ]],
            ['h' => '5. Privacy and storage', 'p' => [
                'Metadata such as camera details and GPS location is removed by default. Your files are only available to your browser or your account, and they are deleted automatically 1 hour (guests) or 24 hours (accounts) after your last activity. Only anonymous statistics such as file sizes are kept.',
                'Tayon Integration Keys are used only to read and add images in your media library and are stored encrypted when you choose to save them.',
            ]],
        ],
        'faq' => [
            ['q' => 'Why is the WebP file sometimes bigger?', 'a' => 'It can happen with tiny or already heavily compressed images, or in lossless mode with photos. Lower the quality, set a maximum file size, or keep the original for those files.'],
            ['q' => 'Is the conversion done in my browser?', 'a' => 'No. It runs on our server, so the result is the same in every browser and on every device. The editor preview in your browser matches the server result closely.'],
            ['q' => 'Which quality should I use?', 'a' => '75 to 85 is a good range for photos on websites. Use lossless for logos, icons, diagrams and screenshots with text.'],
        ],
    ],

    'pages' => [
        'jpg' => [
            'h1' => 'JPG to WebP converter',
            'intro' => 'Turn JPG and JPEG photos into WebP files that are usually a quarter to a third smaller, without visible quality loss. Convert a whole batch at once, resize and crop on the way.',
            'steps_title' => 'How to convert JPG to WebP',
            'steps' => [
                ['t' => 'Drop your JPG files', 'd' => 'Add up to 10 photos at once, or 50 with a free account. Phone photos are rotated the right way automatically.'],
                ['t' => 'Pick a quality', 'd' => '80 is a good default for websites. Set a maximum file size if your site or platform has a limit.'],
                ['t' => 'Download the WebP files', 'd' => 'Download each image or a ZIP with all of them. The savings are shown for every file.'],
            ],
            'body_title' => 'Lighter photos for faster pages',
            'body' => [
                'WebP uses a more modern compression than JPG, so the same photo needs fewer bytes. On image-heavy pages such as galleries, product listings and blogs, that adds up to seconds of loading time.',
                'Camera metadata and GPS location are removed by default, which also saves a few kilobytes per image and protects your privacy.',
            ],
            'faq' => [
                ['q' => 'How much smaller is WebP than JPG?', 'a' => 'Typically 25–35% smaller at the same visual quality. Large photos resized for the web can be 80–95% smaller than the camera original.'],
                ['q' => 'Can I convert JPEG files too?', 'a' => 'Yes. JPG and JPEG are the same format with a different file extension.'],
                ['q' => 'Can I go back from WebP to JPG?', 'a' => 'WebImage only creates WebP. Keep your originals if you may need JPG files later.'],
            ],
        ],
        'png' => [
            'h1' => 'PNG to WebP converter',
            'intro' => 'Convert PNG images to WebP and keep their transparency. Use lossy compression for photos and illustrations, or lossless for logos, icons and screenshots that must stay pixel-perfect.',
            'steps_title' => 'How to convert PNG to WebP',
            'steps' => [
                ['t' => 'Add your PNG files', 'd' => 'Drop the files or pick them from your Tayon media library. Transparent backgrounds are kept.'],
                ['t' => 'Choose lossy or lossless', 'd' => 'Lossy gives the smallest files. Turn on lossless for graphics with sharp edges and text.'],
                ['t' => 'Convert and download', 'd' => 'Get each WebP file or a ZIP, and copy the HTML to paste in your site.'],
            ],
            'body_title' => 'Transparency without the weight',
            'body' => [
                'PNG is great for graphics but heavy for photos. WebP supports transparency in both lossy and lossless modes, so a product photo with a transparent background can be many times lighter than the PNG.',
                'For logos and screenshots, lossless WebP is usually around a quarter smaller than an optimised PNG, with exactly the same pixels.',
            ],
            'faq' => [
                ['q' => 'Is transparency preserved?', 'a' => 'Yes, in both lossy and lossless modes.'],
                ['q' => 'When should I use lossless?', 'a' => 'For logos, icons, diagrams and screenshots with text, where every pixel counts. For photos, lossy at quality 80–90 is much smaller.'],
                ['q' => 'Can I put a transparent PNG on a coloured background?', 'a' => 'Yes. Use “Fit inside a box” with a background colour, which also centres the image in an exact size.'],
            ],
        ],
        'resize' => [
            'h1' => 'Resize images for your website',
            'intro' => 'Most cameras and phones produce images far bigger than a website needs. Resize them to the right width, fit them in a box or fill an exact size, and create responsive copies in one step.',
            'steps_title' => 'How to resize images for the web',
            'steps' => [
                ['t' => 'Choose how to resize', 'd' => 'Set a width or height, fit inside a box, fill an exact size (cropping the excess) or scale by a percentage.'],
                ['t' => 'Add extra sizes', 'd' => 'Select widths such as 480, 768 and 1024 px to create srcset copies for phones and tablets.'],
                ['t' => 'Convert and paste', 'd' => 'Download the files and copy the img srcset HTML that WebImage writes for you.'],
            ],
            'body_title' => 'The right size for every screen',
            'body' => [
                'A 4000-pixel photo shown in a 1200-pixel column wastes bandwidth and slows the page down. As a rule of thumb, full-width hero images need about 1920 px, content images 1200 px and thumbnails 400–600 px.',
                'With srcset, the browser picks the smallest file that looks sharp on each screen, so phones download much less than desktops.',
            ],
            'faq' => [
                ['q' => 'What size should website images be?', 'a' => 'Full-width banners about 1920 px wide, blog and content images about 1200 px, and thumbnails 400–600 px. Add smaller srcset widths for phones.'],
                ['q' => 'Will small images be enlarged?', 'a' => 'No, unless you turn on “Allow enlarging small images”. Enlarging makes images blurry.'],
                ['q' => 'What is the difference between fit and fill?', 'a' => 'Fit keeps the whole image inside the box. Fill covers the whole box and crops what does not fit, so the output is always the exact size.'],
            ],
        ],
        'crop' => [
            'h1' => 'Crop images online',
            'intro' => 'Crop photos to a square, 16:9, 4:5, a story format or an Open Graph image in one click, or draw the exact area you want. Rotate and flip too, then download light WebP files.',
            'steps_title' => 'How to crop an image',
            'steps' => [
                ['t' => 'Pick a format', 'd' => 'Choose a crop preset for the whole batch. Each image is cropped from the centre.'],
                ['t' => 'Adjust the area', 'd' => 'Open the editor on any image to move and resize the crop box, rotate or flip it.'],
                ['t' => 'Convert', 'd' => 'Presets such as Open Graph and hero also resize to the right pixel size automatically.'],
            ],
            'body_title' => 'Crops for social, blogs and banners',
            'body' => [
                'Every platform has its favourite shape: square for profiles and shops, 4:5 for feeds, 9:16 for stories, 1200×630 for link previews and 16:9 for banners and videos.',
                'Cropping before converting also makes the file smaller, because there are fewer pixels to store.',
            ],
            'faq' => [
                ['q' => 'What size is an Open Graph image?', 'a' => '1200×630 pixels. Choose the “Open Graph 1200×630” crop and WebImage crops and resizes to that size.'],
                ['q' => 'Can I crop each image differently?', 'a' => 'Yes. The batch crop is centred, and the editor lets you choose a different area for any image.'],
                ['q' => 'Can I rotate photos?', 'a' => 'Yes, in 90° steps, and flip horizontally or vertically. Phone photos are also turned the right way automatically.'],
            ],
        ],
        'overlay' => [
            'h1' => 'Darken an image so text is readable',
            'intro' => 'Putting a headline on a photo? Add a dark overlay over the whole image, a gradient behind the text, a soft text box or a spotlight that darkens everything else. Choose the colour and the opacity.',
            'steps_title' => 'How to add an overlay to an image',
            'steps' => [
                ['t' => 'Add your images', 'd' => 'This page starts with a 40% black overlay on every image. Change or remove it in the editor.'],
                ['t' => 'Shape the overlay', 'd' => 'Use the whole image, a rectangle, square, rounded box, circle, ellipse, gradient or vignette. Drag it into place and soften the edges.'],
                ['t' => 'Convert to WebP', 'd' => 'Apply it to one image or to the whole batch, then download the result.'],
            ],
            'body_title' => 'Contrast for headlines, buttons and banners',
            'body' => [
                'White text on a busy photo is hard to read, and that hurts both design and accessibility. A dark layer of 30–60% usually fixes it without hiding the picture.',
                'Gradients keep most of the photo bright and only darken where the text goes. Coloured overlays in your brand colour turn ordinary photos into consistent banners.',
            ],
            'faq' => [
                ['q' => 'How dark should the overlay be?', 'a' => 'Between 30% and 60% black works for most photos with white text. Brighter photos need more.'],
                ['q' => 'Can I darken only part of the image?', 'a' => 'Yes. Use a rectangle, rounded box, circle or gradient and drag it where the text goes. Turn on “Invert” to darken everything outside the shape instead.'],
                ['q' => 'Can I use a colour other than black?', 'a' => 'Yes, any colour, for example your brand colour at 50% for a tinted look.'],
            ],
        ],
    ],

    'llms' => [
        'summary' => 'Free online image to WebP converter by Tayon. Upload JPG, JPEG, PNG or WebP images in batches (up to 10 as a guest, 50 with a free account), or pick them from a Tayon media library. Resize (width, height, fit, fill, exact, percentage), crop with presets (1:1, 16:9, 4:5, 9:16, Open Graph 1200×630, hero 1920×1080) or a drawn area, rotate and flip, adjust brightness, contrast, saturation, grayscale and blur, and add overlays for readable text (whole image, rectangle, square, rounded box, circle, ellipse, gradient, vignette; colour, opacity, soft edge, invert). Encode WebP with a quality slider, lossless mode or a maximum file size, create srcset widths and download files or a ZIP, or save them to Tayon. Metadata is removed and files are deleted after 1 hour (guests) or 24 hours (accounts). Hourly limits: 20 images for guests, 50 for accounts, none with a connected Tayon account. Available in English, Portuguese (Brazil) and Spanish.',
    ],
];
