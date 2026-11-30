<?php

namespace App\Modules\Ingestion\Application;

interface StructuredAiProvider
{
    public function name(): string;

    public function model(): string;

    /** @param list<string> $allowedFields
     * @return array{provider:string,model:string,fields:array<string,mixed>,evidence:array<string,string>,input_tokens:int,output_tokens:int,estimated_cost_minor:int}
     */
    public function extract(string $untrustedText, array $allowedFields): array;
}
