<?php
namespace Tests;
final class TestResponse
{
    public function __construct(public int $status,public string $body,public array $headers){}
    private function check(bool $ok,string $message): static { TestCase::$assertions++;if(!$ok)throw new \RuntimeException($message.' status='.$this->status.' body='.substr($this->body,0,700));return $this; }
    public function assertStatus(int $s): static { return $this->check($s===$this->status,'Expected HTTP '.$s); }
    public function assertOk(): static { return $this->assertStatus(200); }
    public function assertCreated(): static { return $this->assertStatus(201); }
    public function assertSuccessful(): static { return $this->check($this->status>=200&&$this->status<300,'Expected success'); }
    public function assertForbidden(): static { return $this->assertStatus(403); }
    public function assertUnauthorized(): static { return $this->assertStatus(401); }
    public function assertUnprocessable(): static { return $this->assertStatus(422); }
    public function assertNotFound(): static { return $this->assertStatus(404); }
    public function assertSee(string $v): static { return $this->check(str_contains($this->body,$v),'Expected text '.$v); }
    public function assertDontSee(string $v): static { return $this->check(!str_contains($this->body,$v),'Private/unexpected text '.$v); }
    public function json(?string $path=null): mixed { $v=json_decode($this->body,true,512,JSON_THROW_ON_ERROR);if($path!==null)foreach(explode('.',$path)as $k)$v=$v[$k]??null;return $v; }
    public function assertJsonPath(string $path,mixed $v): static { return $this->check($this->json($path)===$v,'JSON mismatch '.$path); }
    public function assertJsonCount(int $n,string $path): static { return $this->check(count($this->json($path))===$n,'JSON count '.$path); }
    public function assertJsonValidationErrors(string $field): static { return $this->check($this->json('errors.'.$field)!==null,'Missing validation error '.$field); }
    public function assertJsonStructure(array $keys): static { $json=$this->json();foreach($keys as $key)$this->check(array_key_exists($key,$json),'Missing JSON '.$key);return $this; }
    public function assertRedirect(string $path): static { $this->assertStatus(302);return $this->check(($this->headers['location']??null)===$path,'Redirect mismatch '.$path); }
}
