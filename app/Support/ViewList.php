<?php
namespace App\Support;

/** Danh sách chỉ phục vụ template: không truy vấn DB, không lưu model. */
class ViewList implements \IteratorAggregate,\Countable,\ArrayAccess,\JsonSerializable
{
    public function __construct(protected array $items=[]){}
    public function getIterator(): \Traversable { yield from $this->items; }
    public function count(): int { return count($this->items); }
    public function all(): array { return $this->items; }
    public function filter(callable $fn): self { return new self(array_filter($this->items,$fn)); }
    public function isNotEmpty(): bool { return (bool)$this->items; }
    public function isEmpty(): bool { return !$this->items; }
    public function first(): mixed { return reset($this->items)?:null; }
    public function where(string $key,mixed $value): self { return new self(array_filter($this->items,fn($r)=>data_get($r,$key)==$value)); }
    public function firstWhere(string $key,mixed $value): mixed { return $this->where($key,$value)->first(); }
    public function contains(string $key,mixed $value): bool { return $this->firstWhere($key,$value)!==null; }
    public function map(callable $fn): self { return new self(array_map($fn,$this->items)); }
    public function pluck(string $field,?string $key=null): self { $out=[];foreach($this->items as $r){if($key!==null)$out[data_get($r,$key)]=data_get($r,$field);else $out[]=data_get($r,$field);}return new self($out); }
    public function sum(string $field): int|string { $n='0';foreach($this->items as $r)$n=bcadd($n,(string)data_get($r,$field,0),0);return $n; }
    public function groupBy(callable|string $key): self { $out=[];foreach($this->items as $r){$k=is_callable($key)?$key($r):data_get($r,$key);$out[$k][]=$r;}return new self(array_map(fn($r)=>new self($r),$out)); }
    public function sortBy(string $key): self { $out=$this->items;uasort($out,fn($a,$b)=>data_get($a,$key)<=>data_get($b,$key));return new self($out); }
    public function implode(string $separator): string { return implode($separator,$this->items); }
    public function offsetExists(mixed $offset): bool { return isset($this->items[$offset]); }
    public function offsetGet(mixed $offset): mixed { return $this->items[$offset]??null; }
    public function offsetSet(mixed $offset,mixed $value): void { throw new \LogicException('Danh sách view chỉ đọc.'); }
    public function offsetUnset(mixed $offset): void { throw new \LogicException('Danh sách view chỉ đọc.'); }
    public function jsonSerialize(): array { return $this->items; }
}
