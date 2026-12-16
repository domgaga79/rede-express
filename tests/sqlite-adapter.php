<?php
// Test-only adapter; not loaded by production.
final class TestPDO extends PDO {
 public FFI $ffi; public mixed $handle; private bool $tx=false;
 public function __construct(string $file){$this->ffi=FFI::cdef('typedef struct sqlite3 sqlite3; typedef struct sqlite3_stmt sqlite3_stmt; int sqlite3_open(const char*,sqlite3**); int sqlite3_close(sqlite3*); const char *sqlite3_errmsg(sqlite3*); int sqlite3_prepare_v2(sqlite3*,const char*,int,sqlite3_stmt**,const char**); int sqlite3_bind_null(sqlite3_stmt*,int); int sqlite3_bind_text(sqlite3_stmt*,int,const char*,int,void*); int sqlite3_step(sqlite3_stmt*); int sqlite3_column_count(sqlite3_stmt*); const char *sqlite3_column_name(sqlite3_stmt*,int); const unsigned char *sqlite3_column_text(sqlite3_stmt*,int); int sqlite3_column_type(sqlite3_stmt*,int); int sqlite3_finalize(sqlite3_stmt*); long long sqlite3_last_insert_rowid(sqlite3*); int sqlite3_changes(sqlite3*);','libsqlite3.so.0');$p=$this->ffi->new('sqlite3 *');if($this->ffi->sqlite3_open($file,FFI::addr($p)))throw new RuntimeException('SQLite open');$this->handle=$p;$this->exec('PRAGMA foreign_keys=ON');}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new TestStmt($this,$query);}
 public function exec(string $statement):int|false{$s=$this->prepare($statement);$s->execute();return $this->ffi->sqlite3_changes($this->handle);}
 public function beginTransaction():bool{$this->exec('BEGIN');return $this->tx=true;}
 public function commit():bool{$this->exec('COMMIT');$this->tx=false;return true;}
 public function rollBack():bool{$this->exec('ROLLBACK');$this->tx=false;return true;}
 public function inTransaction():bool{return $this->tx;}
 public function lastInsertId(?string $name=null):string|false{return (string)$this->ffi->sqlite3_last_insert_rowid($this->handle);}
 public function __destruct(){$this->ffi->sqlite3_close($this->handle);}
}
final class TestStmt extends PDOStatement {
 private array $data=[];private int $i=0;
 public function __construct(private TestPDO $d,private string $sql){}
 public function execute(?array $params=null):bool{$this->data=[];$this->i=0;$f=$this->d->ffi;$sql=str_replace([' ON DUPLICATE KEY UPDATE chave=chave',' FOR UPDATE'],[' ON CONFLICT(chave) DO NOTHING',''],$this->sql);$p=$f->new('sqlite3_stmt *');if($f->sqlite3_prepare_v2($this->d->handle,$sql,-1,FFI::addr($p),null)!==0)throw new RuntimeException($f->sqlite3_errmsg($this->d->handle));try{foreach(array_values($params??[]) as $i=>$v){if($v===null)$f->sqlite3_bind_null($p,$i+1);else $f->sqlite3_bind_text($p,$i+1,(string)$v,-1,FFI::cast('void *',-1));}while(($rc=$f->sqlite3_step($p))===100){$row=[];for($i=0;$i<$f->sqlite3_column_count($p);$i++){$k=$f->sqlite3_column_name($p,$i);$type=$f->sqlite3_column_type($p,$i);$v=$type===5?null:FFI::string(FFI::cast('char *',$f->sqlite3_column_text($p,$i)));$row[$k]=$type===1?(int)$v:($type===2?(float)$v:$v);}$this->data[]=$row;}if($rc!==101)throw new RuntimeException($f->sqlite3_errmsg($this->d->handle));}finally{$f->sqlite3_finalize($p);}return true;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->data[$this->i++]??false;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
}
