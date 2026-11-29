<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Catálogo FICTÍCIO para apresentação (marcas inventadas, fotos geradas em SVG).
 * Tudo é marcado com o prefixo "demo" (e-mails @demo.lojanarua.test, slugs demo-*) para poder ser removido
 * com `php artisan demo:catalog --clear`. Idempotente: rodar de novo não duplica.
 */
class DemoCatalogSeeder extends Seeder
{
    public const EMAIL_DOMAIN = 'demo.lojanarua.test';

    /** nome, cidade/UF, bairro, lat, lng, entrega local */
    private const STORES = [
        ['Casa Aurora Eletro', 'Pinheiros', -23.5614, -46.6919, true],
        ['Bairro Tech', 'Moema', -23.6008, -46.6663, true],
        ['Moda Vila', 'Vila Madalena', -23.5546, -46.6911, false],
        ['Pet Feliz', 'Tatuapé', -23.5405, -46.5762, true],
        ['Empório Sabor da Esquina', 'Santana', -23.4985, -46.6292, true],
        ['Ferragens e Casa Central', 'Ipiranga', -23.5886, -46.6096, false],
    ];

    /**
     * categoria (slug), título, preço, % promo, estoque, loja (índice), emoji, matiz, tipo, variações?
     * Marcas (Nexa, Orbi, Vento…) são inventadas.
     */
    private const PRODUCTS = [
        ['eletronicos-celulares', 'Smartphone Nexa N7 128GB 6GB RAM Tela 6,5" Câmera Tripla', 1299.90, 15, 18, 1, '📱', 215, 'premium'],
        ['eletronicos-celulares', 'Smartphone Orbi Lite 64GB Tela 6,1" Dual Chip', 749.00, 0, 25, 1, '📱', 200, 'classic'],
        ['eletronicos-celulares', 'Carregador Turbo 33W USB-C com Cabo Nexa', 59.90, 20, 120, 1, '⚡', 45, 'classic'],
        ['eletronicos-celulares', 'Capa Anti Impacto + Película de Vidro para Nexa N7', 34.90, 0, 200, 1, '🛡️', 170, 'classic'],
        ['eletronicos-informatica', 'Notebook Orbi Book 15,6" 8GB 256GB SSD Full HD', 2899.00, 10, 9, 1, '💻', 225, 'premium'],
        ['eletronicos-informatica', 'Mouse Sem Fio Silencioso 2,4GHz Nexa', 49.90, 0, 150, 1, '🖱️', 260, 'classic'],
        ['eletronicos-informatica', 'Teclado Mecânico Compacto RGB Switch Azul', 229.90, 12, 40, 1, '⌨️', 280, 'classic'],
        ['eletronicos-informatica', 'Monitor 24" Full HD 75Hz HDMI Orbi', 649.00, 8, 22, 1, '🖥️', 205, 'premium'],
        ['eletronicos-audio-e-video', 'Fone de Ouvido Bluetooth Sem Fio Nexa Air Pro com Cancelamento de Ruído', 189.90, 25, 60, 0, '🎧', 250, 'premium'],
        ['eletronicos-audio-e-video', 'Caixa de Som Bluetooth Portátil 20W à Prova d\'Água', 149.90, 0, 45, 0, '🔊', 15, 'classic'],
        ['eletronicos-audio-e-video', 'Smart TV 43" 4K Wi-Fi com Controle por Voz Orbi', 1999.00, 14, 12, 0, '📺', 220, 'premium'],
        ['eletronicos-audio-e-video', 'Soundbar 2.1 120W com Subwoofer Bluetooth', 399.00, 0, 17, 0, '🎵', 270, 'classic'],
        ['casa-e-moveis-cozinha', 'Fritadeira Elétrica Air Fryer Digital 4L Vento', 349.90, 18, 35, 0, '🍟', 25, 'premium'],
        ['casa-e-moveis-cozinha', 'Jogo de Panelas Antiaderente 5 Peças Cabo Atérmico', 279.90, 0, 28, 5, '🍳', 5, 'classic'],
        ['casa-e-moveis-cozinha', 'Liquidificador 900W 6 Velocidades Jarra 2L', 139.90, 0, 50, 0, '🥤', 140, 'classic'],
        ['casa-e-moveis-cozinha', 'Cafeteira Elétrica 30 Xícaras com Jarra de Vidro', 129.90, 10, 33, 0, '☕', 30, 'classic'],
        ['casa-e-moveis-cama-mesa-e-banho', 'Jogo de Cama Casal 4 Peças 200 Fios Percal', 169.90, 10, 40, 5, '🛏️', 330, 'classic'],
        ['casa-e-moveis-cama-mesa-e-banho', 'Kit 3 Toalhas de Banho 100% Algodão Felpudas', 119.90, 0, 70, 5, '🛁', 190, 'classic'],
        ['casa-e-moveis-decoracao', 'Luminária de Mesa LED Articulada com Entrada USB', 79.90, 0, 55, 5, '💡', 50, 'classic'],
        ['casa-e-moveis-decoracao', 'Tapete de Sala Antiderrapante 1,50 x 2,00 m', 219.90, 15, 20, 5, '🟫', 20, 'classic'],
        ['casa-e-moveis-moveis', 'Cadeira de Escritório Ergonômica com Apoio Lombar', 599.00, 20, 14, 5, '🪑', 240, 'premium'],
        ['casa-e-moveis-moveis', 'Estante 5 Prateleiras Multiuso Branca', 289.90, 0, 11, 5, '🗄️', 210, 'classic'],
        ['moda-roupas', 'Camiseta Algodão Básica Unissex Vila', 49.90, 0, 0, 2, '👕', 195, 'classic', 'camiseta'],
        ['moda-roupas', 'Calça Jeans Slim Masculina Elastano', 129.90, 15, 0, 2, '👖', 215, 'classic', 'calca'],
        ['moda-roupas', 'Vestido Midi Floral Feminino com Bolsos', 159.90, 0, 30, 2, '👗', 335, 'classic'],
        ['moda-roupas', 'Jaqueta Corta-Vento Impermeável com Capuz', 199.90, 0, 24, 2, '🧥', 160, 'classic'],
        ['moda-calcados', 'Tênis Esportivo Running Amortecido Vento Run', 249.90, 30, 0, 2, '👟', 10, 'premium', 'tenis'],
        ['moda-calcados', 'Sandália Rasteira Conforto Palmilha Macia', 79.90, 0, 45, 2, '🩴', 40, 'classic'],
        ['moda-calcados', 'Bota Casual em Couro Legítimo Cano Curto', 329.90, 10, 16, 2, '🥾', 25, 'premium'],
        ['moda-bolsas-e-acessorios', 'Mochila para Notebook 25L Resistente à Água', 149.90, 0, 38, 2, '🎒', 230, 'classic'],
        ['moda-bolsas-e-acessorios', 'Relógio Digital Esportivo à Prova d\'Água', 99.90, 20, 42, 2, '⌚', 100, 'classic'],
        ['beleza-e-cuidado-pessoal-perfumaria', 'Perfume Floral Feminino 100ml Aurora', 189.90, 15, 26, 2, '🌸', 320, 'premium'],
        ['beleza-e-cuidado-pessoal-perfumaria', 'Perfume Amadeirado Masculino 100ml Tupã', 179.90, 0, 21, 2, '🧴', 35, 'classic'],
        ['beleza-e-cuidado-pessoal-cabelo', 'Secador de Cabelo Profissional 2000W Íon', 159.90, 0, 29, 2, '💨', 300, 'classic'],
        ['beleza-e-cuidado-pessoal-cabelo', 'Kit Shampoo e Condicionador Hidratação Profunda 300ml', 79.90, 10, 60, 2, '🧴', 175, 'classic'],
        ['pet-shop-racoes', 'Ração Premium para Cães Adultos 15kg Frango e Arroz', 189.90, 10, 34, 3, '🐕', 30, 'premium'],
        ['pet-shop-acessorios-pet', 'Arranhador para Gatos 3 Níveis com Toca', 129.90, 0, 19, 3, '🐈', 15, 'classic'],
        ['pet-shop-acessorios-pet', 'Cama Pet Macia Lavável Tamanho M', 89.90, 0, 31, 3, '🐾', 280, 'classic'],
        ['esportes-e-fitness', 'Kit Halteres Ajustáveis 20kg com Barra', 229.90, 0, 15, 3, '🏋️', 355, 'classic'],
        ['esportes-e-fitness', 'Tapete de Yoga Antiderrapante 6mm com Alça', 69.90, 0, 65, 3, '🧘', 150, 'classic'],
        ['esportes-e-fitness', 'Bicicleta Aro 29 21 Marchas Freio a Disco', 1399.00, 12, 7, 3, '🚲', 200, 'premium'],
        ['esportes-e-fitness', 'Bola de Futebol de Campo Oficial Costurada', 119.90, 0, 48, 3, '⚽', 120, 'classic'],
        ['brinquedos-e-hobbies', 'Blocos de Montar 500 Peças Compatível com Base', 129.90, 0, 40, 3, '🧱', 5, 'classic'],
        ['brinquedos-e-hobbies', 'Boneca Articulada com Acessórios e Casinha', 99.90, 15, 36, 3, '🪆', 330, 'classic'],
        ['brinquedos-e-hobbies', 'Carrinho de Controle Remoto 4x4 Recarregável', 149.90, 0, 27, 3, '🚗', 90, 'classic'],
        ['brinquedos-e-hobbies', 'Jogo de Tabuleiro Estratégia para a Família', 119.90, 0, 33, 3, '🎲', 265, 'classic'],
        ['ferramentas-e-construcao-ferramentas', 'Furadeira de Impacto 650W com Maleta e Brocas', 249.90, 17, 20, 5, '🔧', 40, 'premium'],
        ['ferramentas-e-construcao-ferramentas', 'Jogo de Chaves e Soquetes 40 Peças', 89.90, 0, 44, 5, '🔩', 210, 'classic'],
        ['ferramentas-e-construcao-ferramentas', 'Trena a Laser 40m Digital', 139.90, 0, 18, 5, '📏', 150, 'classic'],
        ['ferramentas-e-construcao-eletrica', 'Kit 10 Lâmpadas LED 9W Branca Fria Bivolt', 59.90, 0, 90, 5, '🔌', 55, 'classic'],
        ['automotivo', 'Aspirador de Pó Automotivo Portátil 12V', 99.90, 0, 30, 5, '🚗', 200, 'classic'],
        ['automotivo', 'Câmera de Ré Veicular com Visão Noturna', 119.90, 10, 23, 5, '📷', 220, 'classic'],
        ['automotivo', 'Capa Protetora para Carro Impermeável Tamanho G', 139.90, 0, 26, 5, '🚘', 190, 'classic'],
        ['alimentos-e-bebidas-mercearia', 'Café Torrado e Moído Especial 500g Grão Selecionado', 24.90, 0, 150, 4, '☕', 30, 'classic'],
        ['alimentos-e-bebidas-mercearia', 'Azeite de Oliva Extra Virgem 500ml', 39.90, 10, 80, 4, '🫒', 95, 'classic'],
        ['alimentos-e-bebidas-mercearia', 'Kit 6 Geleias Artesanais de Frutas Vermelhas', 74.90, 0, 40, 4, '🍓', 350, 'classic'],
        ['alimentos-e-bebidas-bebidas', 'Suco Integral de Uva 1,5L Caixa com 6 Unidades', 59.90, 0, 55, 4, '🍇', 285, 'classic'],
        ['alimentos-e-bebidas-hortifruti', 'Cesta de Frutas da Estação 4kg Selecionadas', 44.90, 0, 30, 4, '🍎', 5, 'classic'],
        ['alimentos-e-bebidas-padaria', 'Pão de Fermentação Natural 600g Assado Hoje', 18.90, 0, 40, 4, '🍞', 35, 'classic'],
    ];

    private const COMMENTS = [
        5 => ['Chegou rápido e exatamente como na foto. Recomendo!', 'Excelente custo-benefício, loja muito atenciosa.', 'Produto de ótima qualidade, retirei na loja no mesmo dia.', 'Superou as expectativas. Comprarei novamente.'],
        4 => ['Muito bom, só a embalagem poderia ser melhor.', 'Produto bom, entrega dentro do prazo.', 'Gostei! Atendimento rápido do vendedor.'],
        3 => ['Atende ao básico, esperava um pouco mais.', 'Razoável pelo preço.'],
    ];

    public function run(): void
    {
        $this->call(CategorySeeder::class);
        mt_srand(2026); // dados sempre iguais entre execuções

        $stores = $this->stores();
        $buyers = $this->buyers();
        $created = 0;

        foreach (self::PRODUCTS as $i => $row) {
            [$catSlug, $title, $price, $promoPct, $stock, $storeIdx, $emoji, $hue, $type] = $row;
            $variantKind = $row[9] ?? null;

            $slug = 'demo-'.Str::slug(Str::limit($title, 60, '')).'-'.($i + 1);
            if (Product::where('slug', $slug)->exists()) {
                continue;
            }

            $store = $stores[$storeIdx];
            $product = $store->products()->create([
                'category_id' => Category::where('slug', $catSlug)->value('id'),
                'title' => $title,
                'slug' => $slug,
                'description' => $this->description($title),
                'price' => $price,
                'promo_price' => $promoPct > 0 ? round($price * (1 - $promoPct / 100), 2) : null,
                'promo_ends_at' => $promoPct > 0 ? now()->addDays(7) : null,
                'stock' => $stock,
                'sku' => 'DEMO-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'condition' => 'new',
                'status' => 'active',
                'listing_type' => $type,
            ]);
            $product->forceFill(['sold_count' => mt_rand(8, 950), 'views_count' => mt_rand(200, 9000)])->save();

            $this->images($product, $emoji, $hue);
            if ($variantKind) {
                $this->variants($product, $variantKind);
            }
            $this->reviews($product, $buyers);
            $created++;
        }

        $this->command?->info("Catálogo de demonstração: {$created} produtos novos (".Product::where('slug', 'like', 'demo-%')->count().' no total).');
    }

    /** Remove tudo que o seeder criou (usuários, lojas, produtos, pedidos, avaliações e imagens). */
    public static function purge(): void
    {
        $users = User::where('email', 'like', '%@'.self::EMAIL_DOMAIN)->pluck('id');
        $storeIds = Store::whereIn('user_id', $users)->pluck('id');

        Order::whereIn('store_id', $storeIds)->orWhereIn('buyer_id', $users)->delete(); // itens e avaliações caem em cascata
        User::whereIn('id', $users)->delete(); // lojas, produtos e imagens caem em cascata
        Storage::disk('public')->deleteDirectory('demo');
    }

    // ---------------------------------------------------------------

    /** @return Store[] */
    private function stores(): array
    {
        $out = [];
        foreach (self::STORES as $i => [$name, $hood, $lat, $lng, $delivery]) {
            $user = User::firstOrCreate(
                ['email' => 'loja'.($i + 1).'@'.self::EMAIL_DOMAIN],
                ['name' => $name, 'password' => Str::random(40), 'role' => 'seller'],
            );
            $out[] = Store::firstOrCreate(['user_id' => $user->id], [
                'name' => $name,
                'slug' => 'demo-'.Str::slug($name),
                'description' => 'Loja fictícia de demonstração — '.$name.', bairro '.$hood.'.',
                'city' => 'São Paulo', 'state' => 'SP', 'neighborhood' => $hood,
                'address' => 'Rua Exemplo, '.(100 + $i * 37), 'zip' => '01000-000',
                'lat' => $lat, 'lng' => $lng,
                'offers_pickup' => true, 'offers_local_delivery' => $delivery,
                'local_delivery_radius_km' => 6, 'local_delivery_fee' => $delivery ? 7.9 : 0,
                'accepts_pay_on_pickup' => true, 'whatsapp' => '(11) 90000-00'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            ]);
        }

        return $out;
    }

    /** @return User[] */
    private function buyers(): array
    {
        $names = ['Ana Souza', 'Bruno Lima', 'Carla Mendes', 'Diego Rocha', 'Elaine Costa', 'Fábio Alves'];

        return array_map(fn ($n, $i) => User::firstOrCreate(
            ['email' => 'cliente'.($i + 1).'@'.self::EMAIL_DOMAIN],
            ['name' => $n, 'password' => Str::random(40), 'role' => 'buyer'],
        ), $names, array_keys($names));
    }

    private function description(string $title): string
    {
        return "{$title}\n\n"
            ."• Produto novo, com garantia do vendedor de 3 meses.\n"
            ."• Retire na loja ou receba em casa (quando a loja oferecer entrega local).\n"
            ."• Nota fiscal disponível mediante solicitação.\n\n"
            .'⚠ Item FICTÍCIO de demonstração de Lojas da Quebrada: não é um produto real à venda.';
    }

    private function variants(Product $product, string $kind): void
    {
        $rows = match ($kind) {
            'camiseta' => collect(['Preta', 'Branca', 'Azul'])->flatMap(fn ($c) => collect(['P', 'M', 'G', 'GG'])->map(fn ($t) => ['Cor' => $c, 'Tamanho' => $t])),
            'calca' => collect([38, 40, 42, 44, 46])->map(fn ($n) => ['Tamanho' => (string) $n]),
            'tenis' => collect([37, 38, 39, 40, 41, 42, 43])->map(fn ($n) => ['Numeração' => (string) $n]),
        };

        $total = 0;
        foreach ($rows->values() as $pos => $options) {
            $stock = mt_rand(0, 14);
            $total += $stock;
            $product->variants()->create(['options' => $options, 'stock' => $stock, 'active' => true, 'position' => $pos]);
        }
        $product->update(['stock' => max($total, 1)]);
    }

    private function reviews(Product $product, array $buyers): void
    {
        $count = mt_rand(3, 6);
        for ($n = 0; $n < $count; $n++) {
            $buyer = $buyers[$n % count($buyers)];
            $rating = [5, 5, 5, 4, 4, 3][mt_rand(0, 5)];

            $order = Order::create([
                'buyer_id' => $buyer->id, 'store_id' => $product->store_id, 'status' => 'completed',
                'delivery_method' => 'pickup', 'payment_method' => 'on_pickup',
                'subtotal' => $product->price, 'total' => $product->price,
            ]);
            $order->items()->create(['product_id' => $product->id, 'title' => $product->title, 'unit_price' => $product->price, 'quantity' => 1]);
            Review::create([
                'order_id' => $order->id, 'product_id' => $product->id, 'store_id' => $product->store_id, 'user_id' => $buyer->id,
                'rating' => $rating, 'comment' => self::COMMENTS[$rating][array_rand(self::COMMENTS[$rating])],
            ]);
        }
    }

    /** 3 ilustrações SVG por produto (capa + 2 ângulos), salvas no disco público. */
    private function images(Product $product, string $emoji, int $hue): void
    {
        $short = e(Str::limit($product->title, 34, '…'));
        $layouts = [
            ['size' => 230, 'dy' => 0, 'a' => 0, 'label' => false],
            ['size' => 150, 'dy' => -20, 'a' => 135, 'label' => true],
            ['size' => 300, 'dy' => 10, 'a' => 45, 'label' => false],
        ];

        foreach ($layouts as $pos => $l) {
            $h2 = ($hue + 40 + $pos * 25) % 360;
            $label = $l['label']
                ? "<rect x='60' y='470' width='480' height='64' rx='14' fill='rgba(255,255,255,.75)'/><text x='300' y='510' font-family='Arial,sans-serif' font-size='24' font-weight='700' text-anchor='middle' fill='#222'>{$short}</text>"
                : '';
            $svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 600 600'>"
                ."<defs><linearGradient id='g' gradientTransform='rotate({$l['a']} .5 .5)'><stop offset='0' stop-color='hsl({$hue},75%,93%)'/><stop offset='1' stop-color='hsl({$h2},65%,80%)'/></linearGradient></defs>"
                ."<rect width='600' height='600' fill='url(#g)'/>"
                ."<circle cx='500' cy='110' r='120' fill='rgba(255,255,255,.35)'/><circle cx='90' cy='520' r='150' fill='rgba(255,255,255,.25)'/>"
                ."<text x='300' y='".(330 + $l['dy'])."' font-size='{$l['size']}' text-anchor='middle' dominant-baseline='middle'>{$emoji}</text>"
                .$label.'</svg>';

            $path = "demo/{$product->slug}-{$pos}.svg";
            Storage::disk('public')->put($path, $svg);
            $product->images()->create(['path' => $path, 'position' => $pos]);
        }
    }
}
