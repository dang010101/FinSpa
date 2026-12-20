<?php
namespace App\Support;
final class Paginator extends ViewList
{
    public function __construct(array $items,private int $totalRows,private int $page,private int $perPage){parent::__construct($items);}
    public static function query(string $sql,array $params=[],int $perPage=15): self
    {
        $page=max(1,min(100000,(int)($_GET['page']??1)));$total=(int)Database::scalar('SELECT COUNT(*) FROM ('.$sql.') finspa_count',$params);
        return new self(Database::all($sql.' LIMIT ? OFFSET ?',[...$params,$perPage,($page-1)*$perPage]),$total,$page,$perPage);
    }
    public function total(): int { return $this->totalRows; }
    public function currentPage(): int { return $this->page; }
    public function hasPages(): bool { return $this->totalRows>$this->perPage; }
    public function onFirstPage(): bool { return $this->page===1; }
    public function hasMorePages(): bool { return $this->page*$this->perPage<$this->totalRows; }
    public function firstItem(): ?int { return $this->items?($this->page-1)*$this->perPage+1:null; }
    public function lastItem(): ?int { return $this->items?($this->firstItem()+count($this->items)-1):null; }
    private function url(int $p): string { return request()->path.'?'.http_build_query(array_merge($_GET,['page'=>$p])); }
    public function previousPageUrl(): ?string { return $this->onFirstPage()?null:$this->url($this->page-1); }
    public function nextPageUrl(): ?string { return $this->hasMorePages()?$this->url($this->page+1):null; }
    public function links(string $unused=''): string
    {
        $last=max(1,(int)ceil($this->totalRows/$this->perPage));$pages=array_unique([1,...range(max(1,$this->page-2),min($last,$this->page+2)),$last]);$elements=[];$previous=0;
        foreach($pages as $page){if($page>$previous+1)$elements[]='…';$elements[] = [$page=>$this->url($page)];$previous=$page;}
        ob_start();partial('operations.partials.pagination',['paginator'=>$this,'elements'=>$elements]);return ob_get_clean();
    }
    public function jsonSerialize(): array { return ['data'=>$this->items,'total'=>$this->totalRows,'per_page'=>$this->perPage,'current_page'=>$this->page,'last_page'=>max(1,(int)ceil($this->totalRows/$this->perPage))]; }
}
