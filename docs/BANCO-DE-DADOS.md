# Estrutura do banco de dados

Gerado a partir de `backend/database/migrations/` (as tabelas `users`, `jobs`, `cache`, `sessions` e `personal_access_tokens` vêm do Laravel/Sanctum; `users` ganha `role`, `phone` e `notify_email`).


## users

| Coluna | Tipo | Notas |
|---|---|---|
| role | string |padrão 'buyer', buyer / seller / admin |
| phone | string | nulo |
| notify_email | boolean | padrão true, preferência: receber também por e-mail |

## stores

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| user_id | foreignId | FK |
| name | string |  |
| slug | string | único |
| description | text | nulo |
| logo_path | string | nulo |
| city | string |  |
| state | string |  |
| neighborhood | string | nulo |
| address | string | nulo |
| lat | decimal | nulo |
| lng | decimal | nulo |
| offers_pickup | boolean | padrão true |
| offers_local_delivery | boolean | padrão false |
| local_delivery_radius_km | unsignedSmallInteger | padrão 5 |
| local_delivery_fee | decimal | padrão 0 |
| created_at | timestamp |  |
| updated_at | timestamp |  |
| vacation_mode | boolean | padrão false, pausa a loja inteira |
| whatsapp | string | nulo |
| handling_time_hours | unsignedSmallInteger | padrão 24, prazo de preparo |
| accepts_pay_on_pickup | boolean | padrão true, pagar na retirada/entrega |

## categories

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| parent_id | foreignId | nulo, FK |
| name | string |  |
| slug | string | único |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## products

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| store_id | foreignId | FK |
| category_id | foreignId | nulo, FK |
| title | string |  |
| slug | string | único |
| description | text | nulo |
| price | decimal |  |
| stock | unsignedInteger | padrão 0 |
| sku | string | nulo |
| condition | string |padrão 'new', new / used |
| status | string |padrão 'active', active / paused |
| external_source | string |nulo, bling / tiny |
| external_id | string | nulo |
| created_at | timestamp |  |
| updated_at | timestamp |  |
| promo_price | decimal | nulo |
| promo_ends_at | timestamp | nulo |
| listing_type | string |padrão 'classic', classic / premium (comissões diferentes) |
| sold_count | unsignedInteger | padrão 0 |
| views_count | unsignedInteger | padrão 0 |

## product_images

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| product_id | foreignId | FK |
| path | string |  |
| position | unsignedSmallInteger | padrão 0 |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## orders

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| buyer_id | foreignId | FK |
| store_id | foreignId | FK |
| status | string | padrão 'pending' |
| delivery_method | string |pickup / local_delivery |
| subtotal | decimal |  |
| shipping_fee | decimal | padrão 0 |
| total | decimal |  |
| delivery_address | json | nulo |
| external_id | string | nulo, id do pedido no ERP |
| created_at | timestamp |  |
| updated_at | timestamp |  |
| discount | decimal | padrão 0 |
| commission | decimal | padrão 0, comissão do marketplace |
| coupon_id | foreignId | nulo, FK |
| carrier | string | nulo |
| tracking_code | string | nulo |
| shipped_at | timestamp | nulo |
| delivered_at | timestamp | nulo |
| cancel_reason | string | nulo |
| payment_method | string |padrão 'on_pickup', pix / card / on_pickup |
| expires_at | timestamp | nulo, pedido online não pago expira |

## order_items

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| order_id | foreignId | FK |
| product_id | foreignId | FK |
| title | string | snapshot |
| unit_price | decimal |  |
| quantity | unsignedInteger |  |
| created_at | timestamp |  |
| updated_at | timestamp |  |
| variant_id | foreignId | nulo, FK |
| variant_label | string | nulo, snapshot, sobrevive à exclusão da variação |

## erp_connections

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| store_id | foreignId | FK |
| provider | string |bling / tiny |
| credentials | text | criptografado (cast encrypted:array) |
| settings | json | nulo, webhook_secret, flags de sync etc. |
| status | string |padrão 'active', active / error / disabled |
| token_expires_at | timestamp | nulo |
| last_synced_at | timestamp | nulo |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## erp_sync_logs

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| erp_connection_id | foreignId | FK |
| type | string |products / stock / order / webhook |
| status | string |success / error |
| message | text | nulo |
| payload | json | nulo |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## coupons

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| store_id | foreignId | FK |
| code | string |  |
| type | string |percent / fixed |
| value | decimal |  |
| min_order | decimal | padrão 0 |
| max_uses | unsignedInteger | nulo |
| used_count | unsignedInteger | padrão 0 |
| starts_at | timestamp | nulo |
| ends_at | timestamp | nulo |
| active | boolean | padrão true |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## product_questions

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| product_id | foreignId | FK |
| user_id | foreignId | FK |
| question | string |  |
| answer | text | nulo |
| answered_at | timestamp | nulo |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## reviews

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| order_id | foreignId | FK |
| product_id | foreignId | FK |
| store_id | foreignId | FK |
| user_id | foreignId | FK |
| rating | unsignedTinyInteger | 1..5 |
| comment | string | nulo |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## store_payment_accounts

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| store_id | foreignId | FK |
| provider | string | mercadopago |
| credentials | text | encrypted:array → ['access_token' => ...] |
| active | boolean | padrão true |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## payments

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| order_id | foreignId | FK |
| provider | string |  |
| method | string |pix / card |
| status | string |padrão 'pending', pending / approved / rejected / cancelled / refunded |
| external_id | string | nulo |
| amount | decimal |  |
| pix_copy_paste | text | nulo |
| pix_qr_base64 | longText | nulo |
| checkout_url | text | nulo |
| expires_at | timestamp | nulo |
| paid_at | timestamp | nulo |
| raw | json | nulo |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## product_variants

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| product_id | foreignId | FK |
| options | json |  |
| sku | string | nulo |
| price | decimal | nulo, null = usa o preço do anúncio |
| stock | unsignedInteger | padrão 0 |
| active | boolean | padrão true |
| position | unsignedSmallInteger | padrão 0 |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## order_messages

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| order_id | foreignId | FK |
| user_id | foreignId | FK, quem escreveu |
| body | text |  |
| read_at | timestamp | nulo, lida pelo outro participante |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## invoices

| Coluna | Tipo | Notas |
|---|---|---|
| id | bigint PK |  |
| order_id | foreignId | FK, único |
| source | string |padrão 'manual', manual / erp |
| status | string |padrão 'issued', processing / issued / error |
| number | string | nulo |
| series | string | nulo |
| access_key | string | nulo, chave de acesso (44 dígitos) |
| issued_at | timestamp | nulo |
| pdf_path | string | nulo, disco privado |
| xml_path | string | nulo |
| external_id | string | nulo, id da nota no ERP |
| error | text | nulo |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## notifications

| Coluna | Tipo | Notas |
|---|---|---|
| id | uuid |  |
| type | string |  |
| notifiable | morphs |  |
| data | text |  |
| read_at | timestamp | nulo |
| created_at | timestamp |  |
| updated_at | timestamp |  |

## Etiquetas de envio (migration 2026_11_06_000008)

- `stores.zip` — CEP do remetente (nulo).
- `orders.label_printed_at` — data da 1ª impressão da etiqueta (nulo).

## Perfis de usuário (`users.role`)

`buyer` (comprador), `seller` (lojista) e `master` (desenvolvedor: acesso total, criado só pelo comando `php artisan master:create`).
