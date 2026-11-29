<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Categorias iniciais (inspiradas nas do Mercado Livre). Idempotente: pode rodar de novo. */
class CategorySeeder extends Seeder
{
    private const TREE = [
        'Alimentos e Bebidas' => ['Padaria', 'Hortifruti', 'Açougue', 'Bebidas', 'Mercearia'],
        'Casa e Móveis' => ['Decoração', 'Cozinha', 'Cama, Mesa e Banho', 'Móveis'],
        'Eletrônicos' => ['Celulares', 'Informática', 'Áudio e Vídeo', 'Acessórios'],
        'Moda' => ['Roupas', 'Calçados', 'Bolsas e Acessórios'],
        'Beleza e Cuidado Pessoal' => ['Perfumaria', 'Cabelo', 'Maquiagem'],
        'Ferramentas e Construção' => ['Ferramentas', 'Elétrica', 'Hidráulica'],
        'Pet Shop' => ['Rações', 'Acessórios Pet'],
        'Esportes e Fitness' => [],
        'Brinquedos e Hobbies' => [],
        'Automotivo' => [],
        'Serviços Locais' => [],
    ];

    public function run(): void
    {
        foreach (self::TREE as $parentName => $children) {
            $parent = Category::firstOrCreate(['slug' => Str::slug($parentName)], ['name' => $parentName]);

            foreach ($children as $childName) {
                Category::firstOrCreate(
                    ['slug' => Str::slug($parentName.'-'.$childName)],
                    ['name' => $childName, 'parent_id' => $parent->id],
                );
            }
        }
    }
}
