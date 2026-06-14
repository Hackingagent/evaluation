<?php

/**
 * AI Helper for Gemini Marking
 */
class AIHelper
{
    private $apiKey;
    private $model = 'gemini-3.5-flash';
    private $apiVersion = 'v1beta'; 

    public function __construct($apiKey)
    {
        $this->apiKey = $apiKey;
    }

    /**
     * Mark an answer using Gemini
     */
    public function markAnswer($questionText, $modelAnswer, $studentAnswer, $maxPoints)
    {
        $prompt = "You are an expert examiner. Grade the following student's answer based on the question and the model answer provided.
        
            Question: $questionText
            Model Answer (Optional): $modelAnswer
            Student Answer: $studentAnswer
            Max points: $maxPoints

            Instructions:
            1. Compare the Student Answer to the Model Answer if provided.
            2. If no Model Answer is provided, evaluate the Student Answer based on the Question using your general academic knowledge.
            3. Provide a score out of $maxPoints and a brief helpful feedback.
            4. Return ONLY a valid JSON object.

            Target JSON format: {\"score\": 10, \"feedback\": \"Excellent answer...\"}";

        $url = "https://generativelanguage.googleapis.com/{$this->apiVersion}/models/{$this->model}:generateContent?key={$this->apiKey}";

        $data = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.1] 
        ];

        $retryCount = 0;
        $maxRetries = 2;
        $response = '';
        $httpCode = 0;

        while ($retryCount <= $maxRetries) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode === 200) break;
            
            // If 503 or 429, wait and retry
            if ($httpCode === 503 || $httpCode === 429) {
                $retryCount++;
                if ($retryCount <= $maxRetries) {
                    sleep(2); // Wait 2 seconds before retry
                    continue;
                }
            }
            break;
        }

        if ($httpCode !== 200) {
            error_log("Gemini API Error (HTTP $httpCode): " . $response);
            return [
                'score' => 0,
                'feedback' => "AI Marking error (HTTP $httpCode). Error: " . (json_decode($response, true)['error']['message'] ?? 'Unknown error')
            ];
        }

        $result = json_decode($response, true);
        $textResponse = $result['candidates'][0]['content']['parts'][0]['text'] ?? '';
        
        // Clean up markdown code blocks if AI returns them
        $jsonStr = preg_replace('/^```json\s*|\s*```$/i', '', trim($textResponse));
        $jsonResult = json_decode($jsonStr, true);
        
        return [
            'score' => $jsonResult['score'] ?? 0,
            'feedback' => $jsonResult['feedback'] ?? "AI Grade: No feedback parsed. Raw: " . substr($jsonStr, 0, 50)
        ];
    }

    /**
     * Mark Multiple Choice Answer (Strict match)
     */
    public function markMCQ($questionText, $modelAnswer, $studentAnswer, $maxPoints)
    {
        if (empty(trim($modelAnswer))) {
            // Fallback to AI marking if lecturer didn't set a correct answer
            return $this->markAnswer($questionText, "(Look at common knowledge for this MCQ)", $studentAnswer, $maxPoints);
        }
        if (trim(strtolower($modelAnswer)) === trim(strtolower($studentAnswer))) {
            return [
                'score' => $maxPoints,
                'feedback' => 'Correct!'
            ];
        }
        return [
            'score' => 0,
            'feedback' => "Incorrect. The correct answer was: $modelAnswer"
        ];
    }
}
