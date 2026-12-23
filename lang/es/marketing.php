<?php

// Copy of the public, indexable pages (App\Support\Seo). Keep the three locales in the same shape.
return [
    'app_name' => 'Tayon WebImage',

    'nav' => [
        'home' => 'Convertidor de imágenes a WebP',
        'how' => 'Cómo funciona',
        'jpg' => 'JPG a WebP',
        'png' => 'PNG a WebP',
        'resize' => 'Redimensionar imagen para web',
        'crop' => 'Recortar imagen online',
        'overlay' => 'Oscurecer imagen para texto',
    ],

    'meta' => [
        'home' => [
            'title' => 'Convertir Imágenes a WebP Gratis: Redimensiona y Recorta | Tayon',
            'description' => 'Convierte JPG y PNG a WebP gratis. Redimensiona, recorta, oscurece la imagen para texto, crea tamaños srcset y descarga un ZIP. Por lotes, sin registro.',
        ],
        'how' => [
            'title' => 'Cómo WebImage Convierte y Optimiza Imágenes | Tayon',
            'description' => 'Qué pasa con tus imágenes: corrección de orientación y color, recorte, redimensionado con nitidez, capas, codificación WebP y borrado tras 1 o 24 horas.',
        ],
        'jpg' => [
            'title' => 'Convertir JPG a WebP: Gratis, por Lotes y Online | Tayon',
            'description' => 'Convierte fotos JPG y JPEG a WebP online. Archivos 25–35% más ligeros con la misma calidad visual. Hasta 50 imágenes por lote, redimensiona y recorta. Gratis.',
        ],
        'png' => [
            'title' => 'Convertir PNG a WebP con Transparencia | Tayon',
            'description' => 'Convierte PNG a WebP sin perder la transparencia. Elige con pérdida para fotos o sin pérdida para logos y capturas de pantalla. Gratis, por lotes, en ZIP.',
        ],
        'resize' => [
            'title' => 'Redimensionar Imagen para Web y Convertir a WebP',
            'description' => 'Redimensiona imágenes al ancho que necesita tu web, encájalas en un cuadro o rellena un tamaño exacto y crea copias srcset para páginas responsive. Gratis.',
        ],
        'crop' => [
            'title' => 'Recortar Imagen Online: 1:1, 16:9, Open Graph y Más',
            'description' => 'Recorta imágenes en cuadrado, 16:9, 4:5, Open Graph 1200×630 o cualquier área que dibujes y guárdalas como WebP ligeros. Recortador de imágenes online gratis.',
        ],
        'overlay' => [
            'title' => 'Oscurecer Imagen para Texto: Capas y Degradados',
            'description' => 'Haz legible el texto sobre fotos: añade una capa oscura, un degradado inferior, un cuadro de texto o un foco, elige el color y la opacidad y exporta en WebP.',
        ],
    ],

    'features_list' => [
        'Convierte imágenes JPG, JPEG, PNG y WebP a WebP',
        'Subida por lotes: hasta 10 imágenes como invitado, 50 con una cuenta gratuita',
        'Redimensiona por ancho, alto, porcentaje, encaja en un cuadro o rellena un tamaño exacto',
        'Recorte visual con preajustes: 1:1, 4:3, 16:9, 9:16, 4:5, Open Graph 1200×630, hero 1920×1080',
        'Capas para que el texto sea legible: imagen completa, rectángulo, cuadrado, cuadro redondeado, círculo, elipse, degradado y viñeta, con color, opacidad, bordes suaves e inversión',
        'Brillo, contraste, saturación, blanco y negro, desenfoque, rotar y voltear',
        'Control de calidad, modo sin pérdida y tamaño máximo de archivo',
        'Anchos extra para imágenes responsive (srcset) y un fragmento HTML listo para pegar',
        'Elimina los metadatos EXIF y GPS y convierte los colores a sRGB',
        'Descarga cada archivo o todo en un ZIP',
        'Elige imágenes de tu biblioteca de medios de Tayon y guarda en ella los archivos WebP',
        'Los archivos se eliminan automáticamente tras 1 hora (invitados) o 24 horas (cuentas)',
        'Gratis, sin necesidad de cuenta. Disponible en inglés, portugués y español',
    ],

    'lang_offer' => 'Esta página también está disponible en español',

    'common' => [
        'try' => 'Convertir imágenes ahora',
        'related' => 'Más herramientas gratis',
        'faq_title' => 'Preguntas frecuentes',
        'read_more' => 'Descubre cómo funciona la conversión',
    ],

    'home' => [
        'h1' => 'Convertidor de imágenes a WebP',
        'lead' => 'Redimensiona, recorta y convierte JPG y PNG a WebP para que tu web cargue más rápido. Gratis, por lotes, sin necesidad de cuenta.',
        'how_title' => 'Cómo convertir imágenes a WebP',
        'steps' => [
            ['t' => 'Añade tus imágenes', 'd' => 'Arrastra archivos JPG, PNG o WebP a la página o elígelos de tu biblioteca de medios de Tayon. Puedes añadir hasta 10 imágenes a la vez, o 50 con una cuenta gratuita.'],
            ['t' => 'Elige los ajustes', 'd' => 'Redimensiona, recorta a un formato como 16:9 u Open Graph, ajusta la calidad y añade capas para que el texto se lea bien. Afina cualquier imagen en el editor visual.'],
            ['t' => 'Convierte y descarga', 'd' => 'Pulsa Convertir a WebP. Descarga cada archivo o un ZIP con todos, copia el HTML para imágenes responsive o guárdalos de nuevo en Tayon.'],
        ],
        'features_title' => 'Todo lo que necesita una imagen web',
        'features' => [
            ['i' => 'mdi-file-image-outline', 't' => 'Archivos más ligeros, mismo aspecto', 'd' => 'Los archivos WebP suelen ser un 25–35% más ligeros que los JPG y mucho más que los PNG, así que las páginas cargan más rápido y puntúan mejor en las Core Web Vitals.'],
            ['i' => 'mdi-crop', 't' => 'Recorta y redimensiona', 'd' => 'Preajustes de recorte para redes sociales, blogs e imágenes de cabecera, o dibuja el área exacta. Redimensiona por ancho, alto, cuadro o porcentaje, sin ampliar imágenes pequeñas.'],
            ['i' => 'mdi-layers-outline', 't' => 'Capas para texto', 'd' => 'Oscurece la imagen completa, un degradado en la parte inferior, un cuadro de texto o todo lo que rodea a un foco. Elige cualquier color y opacidad, con bordes suaves.'],
            ['i' => 'mdi-monitor-cellphone', 't' => 'Tamaños responsive', 'd' => 'Crea anchos de 480, 768, 1024 px y otros de una sola vez, con un fragmento img srcset listo para pegar en tu web.'],
            ['i' => 'mdi-shield-lock-outline', 't' => 'Privado por defecto', 'd' => 'Se eliminan los datos de GPS y de la cámara, y los archivos se borran automáticamente tras 1 hora para invitados o 24 horas para cuentas.'],
            ['i' => 'mdi-folder-image', 't' => 'Integrado con Tayon', 'd' => 'Conecta tu cuenta de Tayon para elegir imágenes de tu biblioteca de medios, guardar en ella los archivos WebP y convertir sin límite por hora.'],
        ],
        'fair_title' => '¿Por qué WebP?',
        'fair_text' => 'Las imágenes suelen ser la parte más pesada de una página web. WebP es compatible con todos los navegadores modernos y mantiene fotos y gráficos nítidos con una fracción del tamaño de un JPG o PNG. Imágenes más ligeras significan páginas más rápidas, mejor posicionamiento en buscadores y menos consumo de datos móviles para tus visitantes.',
        'faq' => [
            ['q' => '¿El convertidor a WebP es gratis?', 'a' => 'Sí. Tayon WebImage es gratis. Los invitados pueden convertir hasta 20 imágenes por hora, las cuentas 50 por hora, y no hay límite por hora con una cuenta de Tayon conectada.'],
            ['q' => '¿Cuántas imágenes puedo convertir a la vez?', 'a' => 'Hasta 10 imágenes de 15 MB cada una por lote sin cuenta, y hasta 50 imágenes de 25 MB cada una con una cuenta gratuita.'],
            ['q' => '¿Mis imágenes perderán calidad?', 'a' => 'Con la calidad predeterminada de 80, la diferencia apenas se nota y el archivo es mucho más ligero. Puedes subir la calidad o usar el modo sin pérdida para logos, iconos y capturas de pantalla.'],
            ['q' => '¿Se mantiene la transparencia del PNG?', 'a' => 'Sí. Las zonas transparentes siguen siendo transparentes en el archivo WebP, y las capas nunca se pintan sobre ellas.'],
            ['q' => '¿Cómo hago legible el texto sobre una foto?', 'a' => 'Abre el editor, elige Capas y añade “Oscurecer todo”, un degradado inferior, un cuadro de texto o un foco. Ajusta el color y la opacidad, y arrastra la forma hasta donde va tu texto.'],
            ['q' => '¿Qué pasa con mis archivos?', 'a' => 'Se procesan en nuestro servidor y se eliminan automáticamente tras 1 hora para invitados o 24 horas para cuentas. Los metadatos, como la ubicación GPS, se eliminan por defecto.'],
            ['q' => '¿Todos los navegadores admiten WebP?', 'a' => 'Sí, todas las versiones actuales de Chrome, Edge, Firefox, Safari (14 y posteriores) y Opera, en ordenador y en móvil, muestran imágenes WebP.'],
            ['q' => '¿Puedo guardar las imágenes en mi cuenta de Tayon?', 'a' => 'Sí. Conecta tu cuenta de Tayon con una Clave de Integración y usa “Guardar en Tayon” para poner los archivos WebP en una carpeta de tu biblioteca de medios. También puedes elegir imágenes de la biblioteca para convertirlas.'],
        ],
        'cta_title' => '¿Listo para acelerar tu web?',
        'cta_text' => 'Arrastra tus imágenes a la parte superior de esta página. Tarda menos de un minuto.',
    ],

    'how' => [
        'h1' => 'Cómo convierte WebImage tus imágenes',
        'intro' => 'Una buena imagen web es ligera, nítida y del tamaño adecuado. Esta página explica cada paso que WebImage aplica a tus archivos y lo que ocurre con ellos después.',
        'sections' => [
            ['h' => '1. Lectura y corrección del original', 'p' => [
                'Cada imagen se comprueba antes de abrirla: solo se aceptan archivos JPG, PNG y WebP, de hasta 12.000 píxeles por lado y 50 megapíxeles.',
                'Las fotos hechas con el móvil suelen llevar una marca de rotación en lugar de estar giradas, así que WebImage las pone en la orientación correcta. Los colores guardados en otros perfiles, como Adobe RGB o CMYK, se convierten a sRGB, el espacio de color que esperan los navegadores.',
            ]],
            ['h' => '2. Recorte, rotación y redimensionado', 'p' => [
                'Primero se aplica el recorte: un recorte centrado para preajustes como 16:9 u Open Graph, o el área exacta que dibujaste en el editor. Después la imagen se redimensiona con un filtro Lanczos de alta calidad y se le aplica un ligero enfoque, porque al reducir el tamaño las fotos pierden nitidez.',
                'Las imágenes pequeñas no se amplían a menos que lo permitas, para que nada quede borroso por accidente. En el modo “Encajar” puedes rellenar el espacio vacío con un color o con una copia desenfocada de la imagen.',
            ]],
            ['h' => '3. Ajustes y capas', 'p' => [
                'A continuación se aplican el brillo, el contraste, la saturación, el blanco y negro y el desenfoque, y luego las capas, en el orden en que las apilaste. Las capas se colocan en relación con la imagen final, así que quedan en el mismo sitio a cualquier tamaño.',
                'Cada capa tiene un color, una opacidad y un borde suave opcional. Las formas invertidas cubren todo lo que queda fuera de ellas, una forma rápida de destacar a una persona o un producto.',
            ]],
            ['h' => '4. Codificación WebP', 'p' => [
                'La imagen se codifica con el ajuste de WebP más lento y eficiente. Con un tamaño máximo de archivo, WebImage busca la calidad más alta que cabe en ese límite. Los anchos extra para srcset se crean a partir de la imagen terminada, así que todos los tamaños se ven igual.',
            ]],
            ['h' => '5. Privacidad y almacenamiento', 'p' => [
                'Los metadatos, como los datos de la cámara y la ubicación GPS, se eliminan por defecto. Tus archivos solo están disponibles para tu navegador o tu cuenta y se borran automáticamente 1 hora (invitados) o 24 horas (cuentas) después de tu última actividad. Solo se guardan estadísticas anónimas, como el tamaño de los archivos.',
                'Las Claves de Integración de Tayon se usan solo para leer y añadir imágenes en tu biblioteca de medios y se guardan cifradas cuando eliges guardarlas.',
            ]],
        ],
        'faq' => [
            ['q' => '¿Por qué el archivo WebP a veces es más grande?', 'a' => 'Puede ocurrir con imágenes muy pequeñas o ya muy comprimidas, o con fotos en modo sin pérdida. Baja la calidad, fija un tamaño máximo de archivo o conserva el original en esos casos.'],
            ['q' => '¿La conversión se hace en mi navegador?', 'a' => 'No. Se realiza en nuestro servidor, así que el resultado es el mismo en cualquier navegador y dispositivo. La vista previa del editor en tu navegador se parece mucho al resultado del servidor.'],
            ['q' => '¿Qué calidad debo usar?', 'a' => 'De 75 a 85 es un buen rango para fotos en sitios web. Usa sin pérdida para logos, iconos, diagramas y capturas de pantalla con texto.'],
        ],
    ],

    'pages' => [
        'jpg' => [
            'h1' => 'Convertir JPG a WebP',
            'intro' => 'Convierte fotos JPG y JPEG en archivos WebP que suelen pesar entre una cuarta y una tercera parte menos, sin pérdida de calidad visible. Convierte un lote entero a la vez y redimensiona y recorta sobre la marcha.',
            'steps_title' => 'Cómo convertir JPG a WebP',
            'steps' => [
                ['t' => 'Arrastra tus archivos JPG', 'd' => 'Añade hasta 10 fotos a la vez, o 50 con una cuenta gratuita. Las fotos del móvil se giran automáticamente a la orientación correcta.'],
                ['t' => 'Elige la calidad', 'd' => '80 es un buen valor predeterminado para webs. Fija un tamaño máximo de archivo si tu web o plataforma tiene un límite.'],
                ['t' => 'Descarga los archivos WebP', 'd' => 'Descarga cada imagen o un ZIP con todas. Se muestra el ahorro de cada archivo.'],
            ],
            'body_title' => 'Fotos más ligeras para páginas más rápidas',
            'body' => [
                'WebP usa una compresión más moderna que JPG, así que la misma foto necesita menos bytes. En páginas con muchas imágenes, como galerías, catálogos de productos y blogs, eso supone segundos de carga.',
                'Los metadatos de la cámara y la ubicación GPS se eliminan por defecto, lo que también ahorra algunos kilobytes por imagen y protege tu privacidad.',
            ],
            'faq' => [
                ['q' => '¿Cuánto más ligero es WebP que JPG?', 'a' => 'Normalmente un 25–35% más ligero con la misma calidad visual. Las fotos grandes redimensionadas para la web pueden pesar un 80–95% menos que el original de la cámara.'],
                ['q' => '¿También puedo convertir archivos JPEG?', 'a' => 'Sí. JPG y JPEG son el mismo formato con distinta extensión de archivo.'],
                ['q' => '¿Puedo volver de WebP a JPG?', 'a' => 'WebImage solo crea WebP. Conserva tus originales si más adelante puedes necesitar archivos JPG.'],
            ],
        ],
        'png' => [
            'h1' => 'Convertir PNG a WebP',
            'intro' => 'Convierte imágenes PNG a WebP sin perder la transparencia. Usa compresión con pérdida para fotos e ilustraciones, o sin pérdida para logos, iconos y capturas de pantalla que deben quedar perfectos al píxel.',
            'steps_title' => 'Cómo convertir PNG a WebP',
            'steps' => [
                ['t' => 'Añade tus archivos PNG', 'd' => 'Arrastra los archivos o elígelos de tu biblioteca de medios de Tayon. Los fondos transparentes se conservan.'],
                ['t' => 'Elige con o sin pérdida', 'd' => 'Con pérdida se obtienen los archivos más pequeños. Activa sin pérdida para gráficos con bordes nítidos y texto.'],
                ['t' => 'Convierte y descarga', 'd' => 'Descarga cada archivo WebP o un ZIP, y copia el HTML para pegarlo en tu web.'],
            ],
            'body_title' => 'Transparencia sin el peso',
            'body' => [
                'PNG es ideal para gráficos, pero pesado para fotos. WebP admite transparencia tanto con pérdida como sin pérdida, así que una foto de producto con fondo transparente puede pesar muchas veces menos que el PNG.',
                'Para logos y capturas de pantalla, WebP sin pérdida suele ser aproximadamente una cuarta parte más ligero que un PNG optimizado, con exactamente los mismos píxeles.',
            ],
            'faq' => [
                ['q' => '¿Se conserva la transparencia?', 'a' => 'Sí, tanto en modo con pérdida como sin pérdida.'],
                ['q' => '¿Cuándo debo usar sin pérdida?', 'a' => 'Para logos, iconos, diagramas y capturas de pantalla con texto, donde cada píxel cuenta. Para fotos, con pérdida a calidad 80–90 es mucho más ligero.'],
                ['q' => '¿Puedo poner un PNG transparente sobre un fondo de color?', 'a' => 'Sí. Usa “Encajar en un cuadro” con un color de fondo, que además centra la imagen en un tamaño exacto.'],
            ],
        ],
        'resize' => [
            'h1' => 'Redimensionar imagen para web',
            'intro' => 'La mayoría de cámaras y móviles generan imágenes mucho más grandes de lo que necesita una web. Redimensiónalas al ancho adecuado, encájalas en un cuadro o rellena un tamaño exacto, y crea copias responsive en un solo paso.',
            'steps_title' => 'Cómo redimensionar imágenes para la web',
            'steps' => [
                ['t' => 'Elige cómo redimensionar', 'd' => 'Fija un ancho o un alto, encaja en un cuadro, rellena un tamaño exacto (recortando lo que sobra) o escala por porcentaje.'],
                ['t' => 'Añade tamaños extra', 'd' => 'Selecciona anchos como 480, 768 y 1024 px para crear copias srcset para móviles y tabletas.'],
                ['t' => 'Convierte y pega', 'd' => 'Descarga los archivos y copia el HTML img srcset que WebImage escribe por ti.'],
            ],
            'body_title' => 'El tamaño adecuado para cada pantalla',
            'body' => [
                'Una foto de 4000 píxeles mostrada en una columna de 1200 píxeles desperdicia ancho de banda y ralentiza la página. Como regla general, las imágenes de cabecera a ancho completo necesitan unos 1920 px, las imágenes de contenido 1200 px y las miniaturas 400–600 px.',
                'Con srcset, el navegador elige el archivo más pequeño que se ve nítido en cada pantalla, así que los móviles descargan mucho menos que los ordenadores.',
            ],
            'faq' => [
                ['q' => '¿Qué tamaño deben tener las imágenes de una web?', 'a' => 'Banners a ancho completo de unos 1920 px, imágenes de blog y contenido de unos 1200 px y miniaturas de 400–600 px. Añade anchos srcset más pequeños para móviles.'],
                ['q' => '¿Se ampliarán las imágenes pequeñas?', 'a' => 'No, a menos que actives “Permitir ampliar imágenes pequeñas”. Ampliar hace que las imágenes se vean borrosas.'],
                ['q' => '¿Qué diferencia hay entre encajar y rellenar?', 'a' => 'Encajar mantiene la imagen completa dentro del cuadro. Rellenar cubre todo el cuadro y recorta lo que no cabe, así que el resultado siempre tiene el tamaño exacto.'],
            ],
        ],
        'crop' => [
            'h1' => 'Recortar imagen online',
            'intro' => 'Recorta fotos en cuadrado, 16:9, 4:5, formato de historias o imagen Open Graph con un clic, o dibuja el área exacta que quieras. También puedes rotar y voltear, y luego descargar archivos WebP ligeros.',
            'steps_title' => 'Cómo recortar una imagen',
            'steps' => [
                ['t' => 'Elige un formato', 'd' => 'Elige un preajuste de recorte para todo el lote. Cada imagen se recorta desde el centro.'],
                ['t' => 'Ajusta el área', 'd' => 'Abre el editor en cualquier imagen para mover y redimensionar el cuadro de recorte, rotarla o voltearla.'],
                ['t' => 'Convierte', 'd' => 'Los preajustes como Open Graph y hero también redimensionan automáticamente al tamaño en píxeles adecuado.'],
            ],
            'body_title' => 'Recortes para redes sociales, blogs y banners',
            'body' => [
                'Cada plataforma tiene su formato favorito: cuadrado para perfiles y tiendas, 4:5 para el feed, 9:16 para historias, 1200×630 para vistas previas de enlaces y 16:9 para banners y vídeos.',
                'Recortar antes de convertir también hace el archivo más ligero, porque hay menos píxeles que guardar.',
            ],
            'faq' => [
                ['q' => '¿Qué tamaño tiene una imagen Open Graph?', 'a' => '1200×630 píxeles. Elige el recorte “Open Graph 1200×630” y WebImage recorta y redimensiona a ese tamaño.'],
                ['q' => '¿Puedo recortar cada imagen de forma distinta?', 'a' => 'Sí. El recorte del lote es centrado, y el editor te permite elegir un área diferente para cualquier imagen.'],
                ['q' => '¿Puedo rotar fotos?', 'a' => 'Sí, en pasos de 90°, y voltear en horizontal o en vertical. Las fotos del móvil también se ponen automáticamente en la orientación correcta.'],
            ],
        ],
        'overlay' => [
            'h1' => 'Oscurecer una imagen para que el texto se lea',
            'intro' => '¿Vas a poner un titular sobre una foto? Añade una capa oscura sobre toda la imagen, un degradado detrás del texto, un cuadro de texto suave o un foco que oscurezca todo lo demás. Elige el color y la opacidad.',
            'steps_title' => 'Cómo añadir una capa a una imagen',
            'steps' => [
                ['t' => 'Añade tus imágenes', 'd' => 'Esta página empieza con una capa negra del 40% en cada imagen. Cámbiala o quítala en el editor.'],
                ['t' => 'Da forma a la capa', 'd' => 'Usa la imagen completa, un rectángulo, cuadrado, cuadro redondeado, círculo, elipse, degradado o viñeta. Arrástrala a su sitio y suaviza los bordes.'],
                ['t' => 'Convierte a WebP', 'd' => 'Aplícala a una imagen o a todo el lote y descarga el resultado.'],
            ],
            'body_title' => 'Contraste para titulares, botones y banners',
            'body' => [
                'El texto blanco sobre una foto recargada es difícil de leer, y eso perjudica tanto al diseño como a la accesibilidad. Una capa oscura del 30–60% suele solucionarlo sin ocultar la imagen.',
                'Los degradados mantienen clara la mayor parte de la foto y solo oscurecen donde va el texto. Las capas con el color de tu marca convierten fotos corrientes en banners coherentes.',
            ],
            'faq' => [
                ['q' => '¿Qué tan oscura debe ser la capa?', 'a' => 'Entre un 30% y un 60% de negro funciona con la mayoría de fotos con texto blanco. Las fotos más claras necesitan más.'],
                ['q' => '¿Puedo oscurecer solo una parte de la imagen?', 'a' => 'Sí. Usa un rectángulo, cuadro redondeado, círculo o degradado y arrástralo hasta donde va el texto. Activa “Invertir” para oscurecer en cambio todo lo que queda fuera de la forma.'],
                ['q' => '¿Puedo usar un color distinto del negro?', 'a' => 'Sí, cualquier color, por ejemplo el color de tu marca al 50% para un efecto tintado.'],
            ],
        ],
    ],

    'llms' => [
        'summary' => 'Convertidor online gratuito de imágenes a WebP de Tayon. Sube imágenes JPG, JPEG, PNG o WebP por lotes (hasta 10 como invitado, 50 con una cuenta gratuita) o elígelas de una biblioteca de medios de Tayon. Redimensiona (ancho, alto, encajar, rellenar, exacto, porcentaje), recorta con preajustes (1:1, 16:9, 4:5, 9:16, Open Graph 1200×630, hero 1920×1080) o un área dibujada, rota y voltea, ajusta brillo, contraste, saturación, escala de grises y desenfoque, y añade capas para que el texto sea legible (imagen completa, rectángulo, cuadrado, cuadro redondeado, círculo, elipse, degradado, viñeta; color, opacidad, borde suave, inversión). Codifica en WebP con control de calidad, modo sin pérdida o tamaño máximo de archivo, crea anchos srcset y descarga los archivos o un ZIP, o guárdalos en Tayon. Los metadatos se eliminan y los archivos se borran tras 1 hora (invitados) o 24 horas (cuentas). Límites por hora: 20 imágenes para invitados, 50 para cuentas, ninguno con una cuenta de Tayon conectada. Disponible en inglés, portugués (Brasil) y español.',
    ],
];
