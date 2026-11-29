<?php
require __DIR__.'/stub.php';
use Illuminate\Support\Facades\Schema;
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $pdo->exec('PRAGMA foreign_keys=ON');
Schema::$pdo = $pdo;
// Equivalente ao users do esqueleto do Laravel
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR NOT NULL, email VARCHAR NOT NULL UNIQUE, email_verified_at DATETIME, password VARCHAR NOT NULL, remember_token VARCHAR, created_at DATETIME, updated_at DATETIME)');
Schema::$tables['users'] = true;

$files = glob(dirname(__DIR__, 2).'/database/migrations/*.php'); sort($files);
$mig = array_map(fn ($f) => [basename($f), require $f], $files);
foreach ($mig as [$n, $m]) { try { $m->up(); echo "up   $n ok\n"; } catch (Throwable $e) { echo "up   $n FALHOU: ".$e->getMessage()."\n"; exit(1); } }

echo "\nTabelas: ".implode(', ', $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN))."\n";
$bad = $pdo->query('PRAGMA foreign_key_check')->fetchAll(); echo "foreign_key_check: ".(count($bad) ? json_encode($bad) : 'ok')."\n";
foreach (Schema::$fks as [$t, $c, $ref]) { if (!isset(Schema::$tables[$ref])) echo "FK quebrada $t.$c -> $ref\n"; }

// Colunas que o código espera
$need = ['stores' => ['zip','lat','lng','vacation_mode','accepts_pay_on_pickup'], 'orders' => ['label_printed_at','payment_method','expires_at','coupon_id','commission','carrier','tracking_code'], 'order_items' => ['variant_id','variant_label'], 'users' => ['role','phone','notify_email'], 'products' => ['promo_price','sold_count','listing_type']];
foreach ($need as $t => $cols) { $have = array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(PDO::FETCH_ASSOC), 'name'); foreach ($cols as $c) if (!in_array($c, $have)) echo "FALTA $t.$c\n"; }

// SQL de verdade (haversine com min() no SQLite, DATE(), agrupamentos)
$pdo->exec("INSERT INTO users(name,email,password,role) VALUES ('A','a@a','x','seller'),('B','b@b','x','buyer')");
$pdo->exec("INSERT INTO stores(user_id,name,slug,city,state,lat,lng) VALUES (1,'L','l','SP','SP',-23.55,-46.63)");
$pdo->exec("INSERT INTO products(store_id,title,slug,price,stock) VALUES (1,'P','p',100,5)");
$pdo->sqliteCreateFunction('radians', fn ($x) => deg2rad($x)); foreach (['cos','sin','acos'] as $f) $pdo->sqliteCreateFunction($f, $f);
$r = $pdo->query("SELECT p.id, (6371 * acos(min(1, cos(radians(-23.55)) * cos(radians(s.lat)) * cos(radians(s.lng) - radians(-46.63)) + sin(radians(-23.55)) * sin(radians(s.lat))))) AS d FROM products p JOIN stores s ON s.id=p.store_id")->fetch(PDO::FETCH_ASSOC);
echo "haversine: ".json_encode($r)."\n";
$pdo->exec("INSERT INTO orders(buyer_id,store_id,delivery_method,subtotal,total,status) VALUES (2,1,'pickup',100,100,'paid')");
$pdo->exec("INSERT INTO order_items(order_id,product_id,title,unit_price,quantity) VALUES (1,1,'P',100,2)");
echo "relatorio: ".json_encode($pdo->query("SELECT DATE(created_at) as day, COUNT(*) c, SUM(total) t FROM orders GROUP BY day")->fetchAll(PDO::FETCH_ASSOC))."\n";
try { $pdo->exec('DELETE FROM products WHERE id=1'); echo "ERRO: apagou produto com venda\n"; } catch (Throwable $e) { echo "FK protege produto vendido: ok\n"; }
try { $pdo->exec("INSERT INTO order_items(order_id,product_id,title,unit_price,quantity) VALUES (99,1,'x',1,1)"); echo "ERRO: FK não barrou\n"; } catch (Throwable $e) { echo "FK barra item órfão: ok\n"; }
$pdo->exec('DELETE FROM orders WHERE id=1'); echo "cascade order_items: ".$pdo->query('SELECT COUNT(*) FROM order_items')->fetchColumn()." restantes\n";

// down() de trás para frente e up de novo
$pdo->exec('PRAGMA foreign_keys=OFF');
foreach (array_reverse($mig) as [$n, $m]) { try { $m->down(); echo "down $n ok\n"; } catch (Throwable $e) { echo "down $n FALHOU: ".$e->getMessage()."\n"; } }
