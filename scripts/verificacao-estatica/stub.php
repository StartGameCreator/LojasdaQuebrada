<?php
namespace Illuminate\Database\Migrations { abstract class Migration { abstract public function up(): void; public function down(): void {} } }

namespace Illuminate\Database\Schema {
  class Col {
    public array $a = ['null' => false, 'default' => null, 'hasDefault' => false, 'unique' => false, 'index' => false, 'fk' => null, 'onDelete' => null, 'pk' => false];
    public function __construct(public string $name, public string $type) {}
    public function nullable(bool $v = true) { $this->a['null'] = $v; return $this; }
    public function default($v) { $this->a['default'] = $v; $this->a['hasDefault'] = true; return $this; }
    public function unique() { $this->a['unique'] = true; return $this; }
    public function index() { $this->a['index'] = true; return $this; }
    public function primary() { $this->a['pk'] = true; return $this; }
    public function after($c) { return $this; }
    public function constrained(?string $table = null) { $this->a['fk'] = $table ?? Blueprint::plural(preg_replace('/_id$/', '', $this->name)); return $this; }
    public function cascadeOnDelete() { $this->a['onDelete'] = 'CASCADE'; return $this; }
    public function nullOnDelete() { $this->a['onDelete'] = 'SET NULL'; return $this; }
  }
  class Blueprint {
    public array $cols = []; public array $indexes = []; public array $drops = [];
    public function __construct(public string $table) {}
    public static function plural(string $s): string { return str_ends_with($s, 'y') ? substr($s, 0, -1).'ies' : $s.'s'; }
    private function add(string $n, string $t) { return $this->cols[] = new Col($n, $t); }
    public function id() { $c = $this->add('id', 'INTEGER'); $c->a['pk'] = true; return $c; }
    public function string($n, $l = 255) { return $this->add($n, 'VARCHAR'); }
    public function text($n) { return $this->add($n, 'TEXT'); }
    public function longText($n) { return $this->add($n, 'TEXT'); }
    public function json($n) { return $this->add($n, 'TEXT'); }
    public function uuid($n) { return $this->add($n, 'VARCHAR'); }
    public function boolean($n) { return $this->add($n, 'TINYINT'); }
    public function decimal($n, $p = 8, $s = 2) { return $this->add($n, 'NUMERIC'); }
    public function timestamp($n) { return $this->add($n, 'DATETIME'); }
    public function unsignedInteger($n) { return $this->add($n, 'INTEGER'); }
    public function unsignedSmallInteger($n) { return $this->add($n, 'INTEGER'); }
    public function unsignedTinyInteger($n) { return $this->add($n, 'INTEGER'); }
    public function foreignId($n) { return $this->add($n, 'INTEGER'); }
    public function timestamps() { $this->add('created_at', 'DATETIME')->nullable(); $this->add('updated_at', 'DATETIME')->nullable(); }
    public function morphs($n) { $this->add($n.'_type', 'VARCHAR'); $this->add($n.'_id', 'INTEGER'); $this->indexes[] = [false, [$n.'_type', $n.'_id']]; }
    public function unique($c) { $this->indexes[] = [true, (array) $c]; }
    public function index($c) { $this->indexes[] = [false, (array) $c]; }
    public function dropColumn($c) { foreach ((array) $c as $x) $this->drops[] = $x; }
    public function dropConstrainedForeignId($c) { $this->drops[] = $c; }
  }
}

namespace Illuminate\Support\Facades {
  class Schema {
    public static \PDO $pdo; public static array $tables = []; public static array $fks = [];
    private static function colSql($c, bool $alter): string {
      $a = $c->a; $s = "\"{$c->name}\" {$c->type}";
      if ($a['pk'] && !$alter) $s .= $c->type === 'INTEGER' ? ' PRIMARY KEY AUTOINCREMENT' : ' PRIMARY KEY';
      if (!$a['null'] && !$a['pk']) $s .= ' NOT NULL';
      if ($a['hasDefault']) $s .= ' DEFAULT '.(is_bool($a['default']) ? (int) $a['default'] : (is_numeric($a['default']) ? $a['default'] : self::$pdo->quote((string) $a['default'])));
      if ($alter && !$a['null'] && !$a['hasDefault']) { $s = str_replace(' NOT NULL', '', $s); } // SQLite não permite NOT NULL sem default no ALTER
      return $s;
    }
    private static function post(string $t, $bp) {
      foreach ($bp->cols as $c) {
        if ($c->a['unique']) self::exec("CREATE UNIQUE INDEX \"{$t}_{$c->name}_u\" ON \"{$t}\" (\"{$c->name}\")");
        if ($c->a['index']) self::exec("CREATE INDEX \"{$t}_{$c->name}_i\" ON \"{$t}\" (\"{$c->name}\")");
      }
      foreach ($bp->indexes as [$u, $cols]) {
        $n = $t.'_'.implode('_', $cols).($u ? '_u' : '_i');
        self::exec('CREATE '.($u ? 'UNIQUE ' : '')."INDEX \"$n\" ON \"$t\" (".implode(',', array_map(fn ($c) => "\"$c\"", $cols)).')');
      }
    }
    private static function exec(string $sql) { self::$pdo->exec($sql); }
    public static function create(string $t, \Closure $fn) {
      $bp = new \Illuminate\Database\Schema\Blueprint($t); $fn($bp);
      $defs = []; foreach ($bp->cols as $c) { $defs[] = self::colSql($c, false); }
      foreach ($bp->cols as $c) if ($c->a['fk']) {
        if (!isset(self::$tables[$c->a['fk']]) && $c->a['fk'] !== $t) throw new \RuntimeException("FK de {$t}.{$c->name} aponta para tabela inexistente '{$c->a['fk']}' (ordem das migrations)");
        $defs[] = "FOREIGN KEY (\"{$c->name}\") REFERENCES \"{$c->a['fk']}\"(id)".($c->a['onDelete'] ? ' ON DELETE '.$c->a['onDelete'] : '');
        self::$fks[] = [$t, $c->name, $c->a['fk']];
      }
      self::exec("CREATE TABLE \"$t\" (".implode(', ', $defs).')');
      self::$tables[$t] = true; self::post($t, $bp);
    }
    public static function table(string $t, \Closure $fn) {
      if (!isset(self::$tables[$t])) throw new \RuntimeException("ALTER em tabela inexistente '$t'");
      $bp = new \Illuminate\Database\Schema\Blueprint($t); $fn($bp);
      foreach ($bp->cols as $c) {
        $sql = "ALTER TABLE \"$t\" ADD COLUMN ".self::colSql($c, true);
        if ($c->a['fk']) { if (!isset(self::$tables[$c->a['fk']])) throw new \RuntimeException("FK inexistente {$c->a['fk']}"); $sql .= " REFERENCES \"{$c->a['fk']}\"(id)".($c->a['onDelete'] ? ' ON DELETE '.$c->a['onDelete'] : ''); self::$fks[] = [$t, $c->name, $c->a['fk']]; }
        self::exec($sql);
      }
      self::post($t, $bp);
      foreach ($bp->drops as $d) { self::exec("ALTER TABLE \"$t\" DROP COLUMN \"$d\""); self::$fks = array_values(array_filter(self::$fks, fn ($f) => !($f[0] === $t && $f[1] === $d))); }
    }
    public static function hasTable(string $t): bool { return isset(self::$tables[$t]); }
    public static function hasColumn(string $t, string $c): bool { if (!isset(self::$tables[$t])) return false; return in_array($c, array_column(self::$pdo->query("PRAGMA table_info(\"$t\")")->fetchAll(\PDO::FETCH_ASSOC), "name")); }
    public static function dropIfExists(string $t) { self::exec("DROP TABLE IF EXISTS \"$t\""); unset(self::$tables[$t]); self::$fks = array_values(array_filter(self::$fks, fn ($f) => $f[0] !== $t)); }
  }
}
