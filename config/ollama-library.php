<?php

// Models offered in the Ollama model library. Sizes are the approximate download size
// in GB; min_ram is the RAM (GB) a computer without a big GPU needs to run the model
// comfortably. Admins can still type any model name from ollama.com/library.
// Tags: chat, code, vision, reasoning, bangla (good with Bangla and other languages), embedding.
return [
    ['name' => 'gemma3:1b', 'size' => 0.8, 'min_ram' => 4, 'tags' => ['chat', 'bangla'], 'note' => 'Smallest. Runs on old or low-RAM computers.'],
    ['name' => 'llama3.2:1b', 'size' => 1.3, 'min_ram' => 4, 'tags' => ['chat'], 'note' => 'Very small and fast, English first.'],
    ['name' => 'llama3.2:3b', 'size' => 2.0, 'min_ram' => 8, 'tags' => ['chat'], 'note' => 'Fast everyday helper on 8 GB RAM.'],
    ['name' => 'qwen3:4b', 'size' => 2.5, 'min_ram' => 8, 'tags' => ['chat', 'reasoning', 'bangla'], 'note' => 'Small model that can think step by step.'],
    ['name' => 'gemma3:4b', 'size' => 3.3, 'min_ram' => 8, 'tags' => ['chat', 'vision', 'bangla'], 'note' => 'Best small model for Bangla. Can read pictures.'],
    ['name' => 'phi4-mini', 'size' => 2.5, 'min_ram' => 8, 'tags' => ['chat', 'reasoning'], 'note' => 'Good at maths and logic for its size.'],
    ['name' => 'qwen3:8b', 'size' => 5.2, 'min_ram' => 16, 'tags' => ['chat', 'reasoning', 'bangla'], 'note' => 'Strong all-rounder. Wants 16 GB RAM or a GPU.'],
    ['name' => 'llama3.1:8b', 'size' => 4.9, 'min_ram' => 16, 'tags' => ['chat'], 'note' => 'Well-known general model.'],
    ['name' => 'deepseek-r1:8b', 'size' => 5.2, 'min_ram' => 16, 'tags' => ['chat', 'reasoning'], 'note' => 'Thinks before it answers. Slower, more careful.'],
    ['name' => 'gemma3:12b', 'size' => 8.1, 'min_ram' => 16, 'tags' => ['chat', 'vision', 'bangla'], 'note' => 'Better Bangla and pictures. A GPU helps a lot.'],
    ['name' => 'qwen3:14b', 'size' => 9.3, 'min_ram' => 24, 'tags' => ['chat', 'reasoning', 'bangla'], 'note' => 'Very good answers. Needs a GPU or 24 GB RAM.'],
    ['name' => 'gpt-oss:20b', 'size' => 14, 'min_ram' => 24, 'tags' => ['chat', 'reasoning'], 'note' => 'OpenAI open model. Best with a 16 GB GPU.'],
    ['name' => 'gemma3:27b', 'size' => 17, 'min_ram' => 32, 'tags' => ['chat', 'vision', 'bangla'], 'note' => 'Large and smart. Needs a strong GPU or 32 GB RAM.'],
    ['name' => 'qwen3:30b', 'size' => 19, 'min_ram' => 32, 'tags' => ['chat', 'reasoning', 'bangla'], 'note' => 'Large model, fast for its size on a good GPU.'],
    ['name' => 'qwen2.5-coder:3b', 'size' => 1.9, 'min_ram' => 8, 'tags' => ['code'], 'note' => 'Small coding helper.'],
    ['name' => 'qwen2.5-coder:7b', 'size' => 4.7, 'min_ram' => 16, 'tags' => ['code'], 'note' => 'Good coding helper for PHP, JavaScript and more.'],
    ['name' => 'qwen2.5-coder:14b', 'size' => 9.0, 'min_ram' => 24, 'tags' => ['code'], 'note' => 'Strong coding model. Needs a GPU.'],
    ['name' => 'qwen2.5vl:7b', 'size' => 6.0, 'min_ram' => 16, 'tags' => ['vision'], 'note' => 'Reads pictures, scans and screenshots.'],
    ['name' => 'llava:7b', 'size' => 4.7, 'min_ram' => 16, 'tags' => ['vision'], 'note' => 'Describes pictures.'],
    ['name' => 'nomic-embed-text', 'size' => 0.3, 'min_ram' => 2, 'tags' => ['embedding'], 'note' => 'Needed for file search. Best for English files.'],
    ['name' => 'bge-m3', 'size' => 1.2, 'min_ram' => 4, 'tags' => ['embedding', 'bangla'], 'note' => 'File search for Bangla and mixed-language files.'],
    ['name' => 'mxbai-embed-large', 'size' => 0.7, 'min_ram' => 4, 'tags' => ['embedding'], 'note' => 'Accurate English file search.'],
];
