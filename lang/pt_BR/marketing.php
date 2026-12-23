<?php

// Copy of the public, indexable pages (App\Support\Seo). Keep the three locales in the same shape.
return [
    'app_name' => 'Tayon WebImage',

    'nav' => [
        'home' => 'Conversor de imagem para WebP',
        'how' => 'Como funciona',
        'jpg' => 'JPG para WebP',
        'png' => 'PNG para WebP',
        'resize' => 'Redimensionar imagem para site',
        'crop' => 'Recortar imagem online',
        'overlay' => 'Escurecer imagem para texto',
    ],

    'meta' => [
        'home' => [
            'title' => 'Converter Imagem para WebP Grátis: Redimensione e Recorte | Tayon',
            'description' => 'Converta JPG e PNG para WebP grátis. Redimensione, recorte, escureça a imagem para texto, gere tamanhos srcset e baixe em ZIP. Em lote, sem cadastro.',
        ],
        'how' => [
            'title' => 'Como o WebImage Converte e Otimiza Imagens | Tayon',
            'description' => 'O que acontece com suas imagens: correção de orientação e cores, recorte, redimensionamento com nitidez, sobreposições, WebP e exclusão após 1 ou 24 horas.',
        ],
        'jpg' => [
            'title' => 'Converter JPG para WebP: Grátis, em Lote e Online | Tayon',
            'description' => 'Converta fotos JPG e JPEG para WebP online. Arquivos 25–35% menores com a mesma qualidade visual. Até 50 imagens por lote, redimensione e recorte. Grátis.',
        ],
        'png' => [
            'title' => 'Converter PNG para WebP com Transparência | Tayon',
            'description' => 'Converta PNG para WebP mantendo a transparência. Use compressão com perdas para fotos ou sem perdas para logos e capturas de tela. Grátis, em lote, em ZIP.',
        ],
        'resize' => [
            'title' => 'Redimensionar Imagem para Site e Converter para WebP',
            'description' => 'Redimensione imagens para a largura que seu site precisa, encaixe numa caixa ou preencha um tamanho exato e gere cópias srcset responsivas. Grátis e rápido.',
        ],
        'crop' => [
            'title' => 'Recortar Imagem Online: 1:1, 16:9, Open Graph e Mais',
            'description' => 'Recorte imagens em quadrado, 16:9, 4:5, Open Graph 1200×630 ou qualquer área que desenhar e salve como WebP leve. Recortador de imagens online grátis.',
        ],
        'overlay' => [
            'title' => 'Escurecer Imagem para Texto: Sobreposições e Degradês',
            'description' => 'Deixe o texto legível sobre fotos: adicione uma camada escura, um degradê, uma caixa de texto ou um holofote, escolha cor e opacidade e exporte em WebP.',
        ],
    ],

    'features_list' => [
        'Converta imagens JPG, JPEG, PNG e WebP para WebP',
        'Envio em lote: até 10 imagens como visitante, 50 com uma conta gratuita',
        'Redimensione por largura, altura, porcentagem, encaixe numa caixa ou preencha um tamanho exato',
        'Recorte visual com predefinições: 1:1, 4:3, 16:9, 9:16, 4:5, Open Graph 1200×630, hero 1920×1080',
        'Sobreposições para deixar o texto legível: imagem inteira, retângulo, quadrado, caixa arredondada, círculo, elipse, degradê e vinheta, com cor, opacidade, bordas suaves e inversão',
        'Brilho, contraste, saturação, preto e branco, desfoque, girar e espelhar',
        'Controle de qualidade, modo sem perdas e tamanho máximo de arquivo',
        'Larguras extras para imagens responsivas (srcset) e um trecho HTML pronto para colar',
        'Remove metadados EXIF e GPS e converte as cores para sRGB',
        'Baixe cada arquivo ou tudo em um ZIP',
        'Escolha imagens da sua biblioteca de mídia Tayon e salve os arquivos WebP nela',
        'Os arquivos são excluídos automaticamente após 1 hora (visitantes) ou 24 horas (contas)',
        'Grátis, sem precisar de conta. Disponível em inglês, português e espanhol',
    ],

    'lang_offer' => 'Esta página também está disponível em português',

    'common' => [
        'try' => 'Converter imagens agora',
        'related' => 'Mais ferramentas grátis',
        'faq_title' => 'Perguntas frequentes',
        'read_more' => 'Veja como funciona a conversão',
    ],

    'home' => [
        'h1' => 'Conversor de imagem para WebP',
        'lead' => 'Redimensione, recorte e converta JPG e PNG para WebP e deixe seu site mais rápido. Grátis, em lote, sem precisar de conta.',
        'how_title' => 'Como converter imagens para WebP',
        'steps' => [
            ['t' => 'Adicione suas imagens', 'd' => 'Arraste arquivos JPG, PNG ou WebP para a página ou escolha-os na sua biblioteca de mídia Tayon. Você pode adicionar até 10 imagens de uma vez, ou 50 com uma conta gratuita.'],
            ['t' => 'Escolha as configurações', 'd' => 'Redimensione, recorte em formatos como 16:9 ou Open Graph, defina a qualidade e adicione sobreposições para o texto ficar legível. Ajuste qualquer imagem no editor visual.'],
            ['t' => 'Converta e baixe', 'd' => 'Clique em Converter para WebP. Baixe cada arquivo ou um ZIP com todos, copie o HTML para imagens responsivas ou salve-os de volta no Tayon.'],
        ],
        'features_title' => 'Tudo o que uma imagem para web precisa',
        'features' => [
            ['i' => 'mdi-file-image-outline', 't' => 'Arquivos menores, mesma aparência', 'd' => 'Arquivos WebP costumam ser 25–35% menores que JPG e muito menores que PNG, então as páginas carregam mais rápido e pontuam melhor nas Core Web Vitals.'],
            ['i' => 'mdi-crop', 't' => 'Recorte e redimensione', 'd' => 'Predefinições de recorte para redes sociais, blog e imagens de destaque, ou desenhe a área exata. Redimensione por largura, altura, caixa ou porcentagem, sem ampliar imagens pequenas.'],
            ['i' => 'mdi-layers-outline', 't' => 'Sobreposições para texto', 'd' => 'Escureça a imagem inteira, um degradê na parte de baixo, uma caixa de texto ou tudo ao redor de um holofote. Escolha qualquer cor e opacidade, com bordas suaves.'],
            ['i' => 'mdi-monitor-cellphone', 't' => 'Tamanhos responsivos', 'd' => 'Gere larguras de 480, 768, 1024 px e outras de uma só vez, com um trecho img srcset pronto para colar no seu site.'],
            ['i' => 'mdi-shield-lock-outline', 't' => 'Privacidade por padrão', 'd' => 'Os dados de GPS e da câmera são removidos, e os arquivos são excluídos automaticamente após 1 hora para visitantes ou 24 horas para contas.'],
            ['i' => 'mdi-folder-image', 't' => 'Integrado ao Tayon', 'd' => 'Conecte sua conta Tayon para escolher imagens da sua biblioteca de mídia, salvar os arquivos WebP nela e converter sem limite por hora.'],
        ],
        'fair_title' => 'Por que WebP?',
        'fair_text' => 'As imagens costumam ser a parte mais pesada de uma página. O WebP é compatível com todos os navegadores modernos e mantém fotos e gráficos nítidos com uma fração do tamanho de um JPG ou PNG. Imagens mais leves significam páginas mais rápidas, melhor posicionamento no Google e menos consumo de dados móveis para seus visitantes.',
        'faq' => [
            ['q' => 'O conversor de WebP é grátis?', 'a' => 'Sim. O Tayon WebImage é grátis. Visitantes podem converter até 20 imagens por hora, contas 50 por hora, e não há limite por hora com uma conta Tayon conectada.'],
            ['q' => 'Quantas imagens posso converter de uma vez?', 'a' => 'Até 10 imagens de 15 MB cada por lote sem conta, e até 50 imagens de 25 MB cada com uma conta gratuita.'],
            ['q' => 'Minhas imagens vão perder qualidade?', 'a' => 'Na qualidade padrão de 80, a diferença é difícil de notar, e o arquivo fica bem menor. Você pode aumentar a qualidade ou usar o modo sem perdas para logos, ícones e capturas de tela.'],
            ['q' => 'A transparência do PNG é mantida?', 'a' => 'Sim. As áreas transparentes continuam transparentes no arquivo WebP, e as sobreposições nunca são pintadas sobre elas.'],
            ['q' => 'Como deixar o texto legível sobre uma foto?', 'a' => 'Abra o editor, escolha Sobreposições e adicione “Escurecer tudo”, um degradê inferior, uma caixa de texto ou um holofote. Defina a cor e a opacidade e arraste a forma para onde vai o texto.'],
            ['q' => 'O que acontece com meus arquivos?', 'a' => 'Eles são processados no nosso servidor e excluídos automaticamente após 1 hora para visitantes ou 24 horas para contas. Metadados como a localização GPS são removidos por padrão.'],
            ['q' => 'Todos os navegadores suportam WebP?', 'a' => 'Sim, todas as versões atuais do Chrome, Edge, Firefox, Safari (14 ou posterior) e Opera, no computador e no celular, exibem imagens WebP.'],
            ['q' => 'Posso salvar as imagens na minha conta Tayon?', 'a' => 'Sim. Conecte sua conta Tayon com uma Chave de Integração e use “Salvar no Tayon” para colocar os arquivos WebP em uma pasta da sua biblioteca de mídia. Você também pode escolher imagens da biblioteca para converter.'],
        ],
        'cta_title' => 'Pronto para acelerar seu site?',
        'cta_text' => 'Arraste suas imagens para o topo desta página. Leva menos de um minuto.',
    ],

    'how' => [
        'h1' => 'Como o WebImage converte suas imagens',
        'intro' => 'Uma boa imagem para web é leve, nítida e do tamanho certo. Esta página explica cada etapa que o WebImage aplica aos seus arquivos e o que acontece com eles depois.',
        'sections' => [
            ['h' => '1. Leitura e correção do original', 'p' => [
                'Cada imagem é verificada antes de ser aberta: só são aceitos arquivos JPG, PNG e WebP, com até 12.000 pixels por lado e 50 megapixels.',
                'Fotos tiradas com celular muitas vezes trazem uma marcação de rotação em vez de estarem realmente giradas, então o WebImage as coloca na posição certa. Cores armazenadas em outros perfis, como Adobe RGB ou CMYK, são convertidas para sRGB, o espaço de cor que os navegadores esperam.',
            ]],
            ['h' => '2. Recorte, rotação e redimensionamento', 'p' => [
                'O recorte é aplicado primeiro: um recorte centralizado para predefinições como 16:9 ou Open Graph, ou a área exata que você desenhou no editor. Depois a imagem é redimensionada com um filtro Lanczos de alta qualidade e recebe um leve aumento de nitidez, porque a redução deixa as fotos com aspecto suave.',
                'Imagens pequenas não são ampliadas, a menos que você permita, para que nada fique desfocado por acidente. No modo “Encaixar”, você pode preencher o espaço vazio com uma cor ou com uma cópia desfocada da imagem.',
            ]],
            ['h' => '3. Ajustes e sobreposições', 'p' => [
                'Em seguida são aplicados brilho, contraste, saturação, preto e branco e desfoque, e depois as sobreposições, na ordem em que você as empilhou. As sobreposições são posicionadas em relação à imagem final, então ficam no mesmo lugar em qualquer tamanho.',
                'Cada sobreposição tem uma cor, uma opacidade e uma borda suave opcional. Formas invertidas cobrem tudo o que está fora delas, um jeito rápido de destacar uma pessoa ou um produto.',
            ]],
            ['h' => '4. Codificação WebP', 'p' => [
                'A imagem é codificada com a configuração de WebP mais lenta e eficiente. Com um tamanho máximo de arquivo, o WebImage procura a maior qualidade que cabe nesse limite. As larguras extras para srcset são geradas a partir da imagem finalizada, então todos os tamanhos ficam iguais.',
            ]],
            ['h' => '5. Privacidade e armazenamento', 'p' => [
                'Metadados como detalhes da câmera e localização GPS são removidos por padrão. Seus arquivos ficam disponíveis apenas para o seu navegador ou a sua conta e são excluídos automaticamente 1 hora (visitantes) ou 24 horas (contas) após sua última atividade. Só guardamos estatísticas anônimas, como o tamanho dos arquivos.',
                'As Chaves de Integração do Tayon são usadas apenas para ler e adicionar imagens na sua biblioteca de mídia e ficam armazenadas de forma criptografada quando você opta por salvá-las.',
            ]],
        ],
        'faq' => [
            ['q' => 'Por que o arquivo WebP às vezes fica maior?', 'a' => 'Isso pode acontecer com imagens muito pequenas ou já muito comprimidas, ou com fotos no modo sem perdas. Reduza a qualidade, defina um tamanho máximo de arquivo ou mantenha o original nesses casos.'],
            ['q' => 'A conversão é feita no meu navegador?', 'a' => 'Não. Ela roda no nosso servidor, então o resultado é o mesmo em qualquer navegador e dispositivo. A prévia do editor no seu navegador fica muito próxima do resultado do servidor.'],
            ['q' => 'Qual qualidade devo usar?', 'a' => 'De 75 a 85 é uma boa faixa para fotos em sites. Use sem perdas para logos, ícones, diagramas e capturas de tela com texto.'],
        ],
    ],

    'pages' => [
        'jpg' => [
            'h1' => 'Converter JPG para WebP',
            'intro' => 'Transforme fotos JPG e JPEG em arquivos WebP que costumam ser de um quarto a um terço menores, sem perda visível de qualidade. Converta um lote inteiro de uma vez, redimensionando e recortando no caminho.',
            'steps_title' => 'Como converter JPG para WebP',
            'steps' => [
                ['t' => 'Arraste seus arquivos JPG', 'd' => 'Adicione até 10 fotos de uma vez, ou 50 com uma conta gratuita. Fotos de celular são giradas para a posição certa automaticamente.'],
                ['t' => 'Escolha a qualidade', 'd' => '80 é um bom padrão para sites. Defina um tamanho máximo de arquivo se o seu site ou plataforma tiver um limite.'],
                ['t' => 'Baixe os arquivos WebP', 'd' => 'Baixe cada imagem ou um ZIP com todas. A economia é mostrada para cada arquivo.'],
            ],
            'body_title' => 'Fotos mais leves para páginas mais rápidas',
            'body' => [
                'O WebP usa uma compressão mais moderna que o JPG, então a mesma foto precisa de menos bytes. Em páginas com muitas imagens, como galerias, listas de produtos e blogs, isso soma segundos de carregamento.',
                'Os metadados da câmera e a localização GPS são removidos por padrão, o que também economiza alguns kilobytes por imagem e protege sua privacidade.',
            ],
            'faq' => [
                ['q' => 'Quanto o WebP é menor que o JPG?', 'a' => 'Normalmente 25–35% menor com a mesma qualidade visual. Fotos grandes redimensionadas para a web podem ficar 80–95% menores que o original da câmera.'],
                ['q' => 'Também posso converter arquivos JPEG?', 'a' => 'Sim. JPG e JPEG são o mesmo formato com extensões de arquivo diferentes.'],
                ['q' => 'Posso voltar de WebP para JPG?', 'a' => 'O WebImage só gera WebP. Guarde seus originais se você puder precisar de arquivos JPG depois.'],
            ],
        ],
        'png' => [
            'h1' => 'Converter PNG para WebP',
            'intro' => 'Converta imagens PNG para WebP e mantenha a transparência. Use compressão com perdas para fotos e ilustrações, ou sem perdas para logos, ícones e capturas de tela que precisam ficar perfeitos pixel a pixel.',
            'steps_title' => 'Como converter PNG para WebP',
            'steps' => [
                ['t' => 'Adicione seus arquivos PNG', 'd' => 'Arraste os arquivos ou escolha-os na sua biblioteca de mídia Tayon. Fundos transparentes são mantidos.'],
                ['t' => 'Escolha com ou sem perdas', 'd' => 'Com perdas gera os menores arquivos. Ative sem perdas para gráficos com bordas nítidas e texto.'],
                ['t' => 'Converta e baixe', 'd' => 'Baixe cada arquivo WebP ou um ZIP e copie o HTML para colar no seu site.'],
            ],
            'body_title' => 'Transparência sem o peso',
            'body' => [
                'O PNG é ótimo para gráficos, mas pesado para fotos. O WebP suporta transparência nos modos com e sem perdas, então uma foto de produto com fundo transparente pode ficar muitas vezes mais leve que o PNG.',
                'Para logos e capturas de tela, o WebP sem perdas costuma ser cerca de um quarto menor que um PNG otimizado, com exatamente os mesmos pixels.',
            ],
            'faq' => [
                ['q' => 'A transparência é preservada?', 'a' => 'Sim, nos modos com e sem perdas.'],
                ['q' => 'Quando devo usar sem perdas?', 'a' => 'Para logos, ícones, diagramas e capturas de tela com texto, em que cada pixel conta. Para fotos, com perdas na qualidade 80–90 gera arquivos bem menores.'],
                ['q' => 'Posso colocar um PNG transparente sobre um fundo colorido?', 'a' => 'Sim. Use “Encaixar numa caixa” com uma cor de fundo, o que também centraliza a imagem em um tamanho exato.'],
            ],
        ],
        'resize' => [
            'h1' => 'Redimensionar imagem para site',
            'intro' => 'A maioria das câmeras e celulares gera imagens muito maiores do que um site precisa. Redimensione para a largura certa, encaixe numa caixa ou preencha um tamanho exato e gere cópias responsivas em uma só etapa.',
            'steps_title' => 'Como redimensionar imagens para a web',
            'steps' => [
                ['t' => 'Escolha como redimensionar', 'd' => 'Defina uma largura ou altura, encaixe numa caixa, preencha um tamanho exato (recortando o excesso) ou escale por porcentagem.'],
                ['t' => 'Adicione tamanhos extras', 'd' => 'Selecione larguras como 480, 768 e 1024 px para gerar cópias srcset para celulares e tablets.'],
                ['t' => 'Converta e cole', 'd' => 'Baixe os arquivos e copie o HTML img srcset que o WebImage escreve para você.'],
            ],
            'body_title' => 'O tamanho certo para cada tela',
            'body' => [
                'Uma foto de 4000 pixels exibida em uma coluna de 1200 pixels desperdiça banda e deixa a página lenta. Como regra geral, imagens de destaque em largura total precisam de cerca de 1920 px, imagens de conteúdo de 1200 px e miniaturas de 400–600 px.',
                'Com srcset, o navegador escolhe o menor arquivo que fica nítido em cada tela, então celulares baixam muito menos que computadores.',
            ],
            'faq' => [
                ['q' => 'Qual deve ser o tamanho das imagens de um site?', 'a' => 'Banners em largura total com cerca de 1920 px, imagens de blog e conteúdo com cerca de 1200 px e miniaturas de 400–600 px. Adicione larguras srcset menores para celulares.'],
                ['q' => 'Imagens pequenas serão ampliadas?', 'a' => 'Não, a menos que você ative “Permitir ampliar imagens pequenas”. Ampliar deixa as imagens desfocadas.'],
                ['q' => 'Qual a diferença entre encaixar e preencher?', 'a' => 'Encaixar mantém a imagem inteira dentro da caixa. Preencher cobre a caixa toda e recorta o que não cabe, então o resultado sempre tem o tamanho exato.'],
            ],
        ],
        'crop' => [
            'h1' => 'Recortar imagem online',
            'intro' => 'Recorte fotos em quadrado, 16:9, 4:5, formato de stories ou imagem Open Graph com um clique, ou desenhe a área exata que quiser. Gire e espelhe também e depois baixe arquivos WebP leves.',
            'steps_title' => 'Como recortar uma imagem',
            'steps' => [
                ['t' => 'Escolha um formato', 'd' => 'Escolha uma predefinição de recorte para o lote inteiro. Cada imagem é recortada a partir do centro.'],
                ['t' => 'Ajuste a área', 'd' => 'Abra o editor em qualquer imagem para mover e redimensionar a caixa de recorte, girar ou espelhar.'],
                ['t' => 'Converta', 'd' => 'Predefinições como Open Graph e hero também redimensionam para o tamanho certo em pixels automaticamente.'],
            ],
            'body_title' => 'Recortes para redes sociais, blogs e banners',
            'body' => [
                'Cada plataforma tem seu formato preferido: quadrado para perfis e lojas, 4:5 para o feed, 9:16 para stories, 1200×630 para prévias de links e 16:9 para banners e vídeos.',
                'Recortar antes de converter também deixa o arquivo menor, porque há menos pixels para armazenar.',
            ],
            'faq' => [
                ['q' => 'Qual o tamanho de uma imagem Open Graph?', 'a' => '1200×630 pixels. Escolha o recorte “Open Graph 1200×630” e o WebImage recorta e redimensiona para esse tamanho.'],
                ['q' => 'Posso recortar cada imagem de um jeito?', 'a' => 'Sim. O recorte do lote é centralizado, e o editor permite escolher uma área diferente para qualquer imagem.'],
                ['q' => 'Posso girar fotos?', 'a' => 'Sim, em passos de 90°, e espelhar na horizontal ou na vertical. Fotos de celular também são colocadas na posição certa automaticamente.'],
            ],
        ],
        'overlay' => [
            'h1' => 'Escurecer imagem para o texto ficar legível',
            'intro' => 'Vai colocar um título sobre uma foto? Adicione uma camada escura sobre a imagem inteira, um degradê atrás do texto, uma caixa de texto suave ou um holofote que escurece todo o resto. Escolha a cor e a opacidade.',
            'steps_title' => 'Como adicionar uma sobreposição a uma imagem',
            'steps' => [
                ['t' => 'Adicione suas imagens', 'd' => 'Esta página começa com uma sobreposição preta de 40% em cada imagem. Altere ou remova no editor.'],
                ['t' => 'Dê forma à sobreposição', 'd' => 'Use a imagem inteira, um retângulo, quadrado, caixa arredondada, círculo, elipse, degradê ou vinheta. Arraste para o lugar e suavize as bordas.'],
                ['t' => 'Converta para WebP', 'd' => 'Aplique em uma imagem ou no lote inteiro e depois baixe o resultado.'],
            ],
            'body_title' => 'Contraste para títulos, botões e banners',
            'body' => [
                'Texto branco sobre uma foto carregada é difícil de ler, e isso prejudica o design e a acessibilidade. Uma camada escura de 30–60% normalmente resolve sem esconder a imagem.',
                'Degradês mantêm a maior parte da foto clara e escurecem só onde fica o texto. Sobreposições na cor da sua marca transformam fotos comuns em banners consistentes.',
            ],
            'faq' => [
                ['q' => 'Quão escura deve ser a sobreposição?', 'a' => 'Entre 30% e 60% de preto funciona para a maioria das fotos com texto branco. Fotos mais claras precisam de mais.'],
                ['q' => 'Posso escurecer só uma parte da imagem?', 'a' => 'Sim. Use um retângulo, caixa arredondada, círculo ou degradê e arraste para onde fica o texto. Ative “Inverter” para escurecer tudo o que está fora da forma.'],
                ['q' => 'Posso usar outra cor além do preto?', 'a' => 'Sim, qualquer cor, por exemplo a cor da sua marca a 50% para um efeito tingido.'],
            ],
        ],
    ],

    'llms' => [
        'summary' => 'Conversor online gratuito de imagens para WebP da Tayon. Envie imagens JPG, JPEG, PNG ou WebP em lote (até 10 como visitante, 50 com uma conta gratuita) ou escolha-as em uma biblioteca de mídia Tayon. Redimensione (largura, altura, encaixar, preencher, exato, porcentagem), recorte com predefinições (1:1, 16:9, 4:5, 9:16, Open Graph 1200×630, hero 1920×1080) ou uma área desenhada, gire e espelhe, ajuste brilho, contraste, saturação, tons de cinza e desfoque e adicione sobreposições para texto legível (imagem inteira, retângulo, quadrado, caixa arredondada, círculo, elipse, degradê, vinheta; cor, opacidade, borda suave, inversão). Codifique em WebP com controle de qualidade, modo sem perdas ou tamanho máximo de arquivo, gere larguras srcset e baixe os arquivos ou um ZIP, ou salve-os no Tayon. Os metadados são removidos e os arquivos são excluídos após 1 hora (visitantes) ou 24 horas (contas). Limites por hora: 20 imagens para visitantes, 50 para contas, nenhum com uma conta Tayon conectada. Disponível em inglês, português (Brasil) e espanhol.',
    ],
];
