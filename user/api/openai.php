<?php
declare(strict_types=1);

function openai_chat(array $messages, float $temperature=0.2): ?array {
  $apiKey = getenv('OPENAI_API_KEY');
  if (!$apiKey){ return null; }

  $payload = [
    'model' => 'gpt-4o-mini',
    'temperature' => $temperature,
    'messages' => $messages,
  ];

  $ch = curl_init('https://api.openai.com/v1/chat/completions');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
      'Authorization: Bearer ' . $apiKey,
      'Content-Type: application/json'
    ],
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE)
  ]);
  $resp = curl_exec($ch);
  if ($resp === false){ curl_close($ch); return null; }
  curl_close($ch);
  $json = json_decode($resp, true);
  return $json ?: null;
}
