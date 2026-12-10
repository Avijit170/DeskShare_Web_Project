<?php
namespace App\Models;

use PDO;
use Exception;
use RuntimeException;
use InvalidArgumentException;
use Throwable;
use App\Core\Database;
use App\Core\Uploader;

/**
 * RoutinePdfParser — Extracts text from uploaded university routine PDFs
 * and uses AI (external Gemini/OpenAI if configured, or built-in smart parser)
 * to structure and merge departmental routines and classrooms.
 */
class RoutinePdfParser {

    /**
     * Extract readable text from a PDF file using pure PHP
     * (decompresses FlateDecode streams and parses BT/ET Tj/TJ operators).
     */
    public function extractTextFromPdf(string $filePath): string {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('Uploaded PDF file could not be read.');
        }

        $raw = file_get_contents($filePath);
        if ($raw === false || $raw === '') {
            throw new RuntimeException('Uploaded PDF file is empty.');
        }

        // If a plain-text file was wrapped or raw text is readable directly, collect stream text
        $chunks = [];

        if (preg_match_all('/stream[\r\n]+(.*?)[\r\n]*endstream/s', $raw, $matches)) {
            foreach ($matches[1] as $streamData) {
                $decoded = $this->tryDecompress($streamData);
                $text    = $this->extractPdfTextOperators($decoded);
                if ($text !== '') {
                    $chunks[] = $text;
                }
            }
        }

        $combined = trim(implode("\n", $chunks));

        // Fallback: if no BT/ET operators matched, try extracting readable parenthesized strings
        if ($combined === '' && preg_match_all('/\(([^()]{3,200})\)\s*Tj/s', $raw, $tjMatches)) {
            $combined = trim(implode("\n", $tjMatches[1]));
        }

        return $combined;
    }

    /**
     * Parse extracted PDF text into structured routine entries.
     *
     * @return array{entries: array<int, array<string, mixed>>, mode: string}
     */
    public function parseRoutineText(string $text, string $deptHint = '', string $batchHint = ''): array {
        $clean = trim($text);
        if ($clean === '') {
            return ['entries' => [], 'mode' => 'built-in'];
        }

        // Try external LLM if configured
        $apiKey   = defined('AI_API_KEY') ? trim((string) AI_API_KEY) : '';
        $provider = defined('AI_PROVIDER') ? strtolower(trim((string) AI_PROVIDER)) : 'gemini';

        if ($apiKey !== '' && function_exists('curl_init')) {
            $llmEntries = $this->parseWithExternalAi($clean, $deptHint, $batchHint, $apiKey, $provider);
            if (!empty($llmEntries)) {
                return ['entries' => $llmEntries, 'mode' => $provider];
            }
        }

        // Built-in smart routine parser
        return [
            'entries' => $this->parseWithBuiltInAi($clean, $deptHint, $batchHint),
            'mode'    => 'built-in',
        ];
    }

    private function tryDecompress(string $data): string {
        $trimmed = ltrim($data, "\r\n");
        if (function_exists('gzuncompress')) {
            $u = @gzuncompress($trimmed);
            if ($u !== false) {
                return $u;
            }
            $u = @gzuncompress($data);
            if ($u !== false) {
                return $u;
            }
        }
        if (function_exists('gzinflate')) {
            $u = @gzinflate($trimmed);
            if ($u !== false) {
                return $u;
            }
        }
        return $data;
    }

    private function extractPdfTextOperators(string $stream): string {
        $lines = [];
        // Match text blocks or individual Tj / TJ operators
        if (preg_match_all('/BT(.*?)ET/s', $stream, $blocks)) {
            foreach ($blocks[1] as $block) {
                $lineParts = [];
                if (preg_match_all('/\[(.*?)\]\s*TJ|\((.*?)\)\s*Tj/s', $block, $ops, PREG_SET_ORDER)) {
                    foreach ($ops as $op) {
                        if (!empty($op[1])) {
                            if (preg_match_all('/\((.*?)\)/s', $op[1], $inner)) {
                                $lineParts[] = implode('', $inner[1]);
                            }
                        } elseif (isset($op[2]) && $op[2] !== '') {
                            $lineParts[] = $op[2];
                        }
                    }
                }
                $line = trim(preg_replace('/\s+/', ' ', $this->unescapePdfString(implode(' ', $lineParts))));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        }
        return implode("\n", $lines);
    }

    private function unescapePdfString(string $s): string {
        return strtr($s, [
            '\\('  => '(',
            '\\)'  => ')',
            '\\\\' => '\\',
            '\\n'  => "\n",
            '\\r'  => ' ',
            '\\t'  => ' ',
        ]);
    }

    /**
     * Built-in AI pattern parser for university class routine lines/tables.
     */
    private function parseWithBuiltInAi(string $text, string $deptHint, string $batchHint): array {
        $entries    = [];
        $currentDay = '';
        $daysMap    = [
            'sun' => 'Sunday', 'sunday' => 'Sunday',
            'mon' => 'Monday', 'monday' => 'Monday',
            'tue' => 'Tuesday', 'tuesday' => 'Tuesday',
            'wed' => 'Wednesday', 'wednesday' => 'Wednesday',
            'thu' => 'Thursday', 'thursday' => 'Thursday',
            'fri' => 'Friday', 'friday' => 'Friday',
            'sat' => 'Saturday', 'saturday' => 'Saturday',
        ];

        $lines = preg_split('/\r?\n/', $text);
        foreach ($lines as $rawLine) {
            $line = trim(preg_replace('/\s+/', ' ', $rawLine));
            if ($line === '') {
                continue;
            }

            // Detect day of week on the line
            $dayOnLine = $currentDay;
            if (preg_match('/\b(Sunday|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sun|Mon|Tue|Wed|Thu|Fri|Sat)\b/i', $line, $dm)) {
                $dayOnLine  = $daysMap[strtolower($dm[1])] ?? $currentDay;
                $currentDay = $dayOnLine;
            }

            // Detect time range: e.g. 09:00 - 10:30, 9:00 AM - 10:30 AM, 14:00-16:00
            if (!preg_match('/(\d{1,2}[:.]\d{2}\s*(?:AM|PM)?)\s*(?:-|–|to)\s*(\d{1,2}[:.]\d{2}\s*(?:AM|PM)?)/i', $line, $tm)) {
                continue;
            }
            $startTime = $this->parseTime24($tm[1]);
            $endTime   = $this->parseTime24($tm[2]);
            if ($startTime === '' || $endTime === '' || $startTime >= $endTime || $dayOnLine === '') {
                continue;
            }

            // Detect Room (e.g. Room 301, SWE Lab 1, CSE Lab 2, Gallery 401, R-302)
            $room = '';
            if (preg_match('/\b((?:Room|Gallery|Hall|R)\s*[-:]?\s*\d+[A-Z]?|[A-Z]{2,5}\s+Lab\s*\d+|Lab\s*[-:]?\s*\d+[A-Z]?)\b/i', $line, $rm)) {
                $room = preg_replace('/\s+/', ' ', trim($rm[1]));
            }
            if ($room === '') {
                continue;
            }

            // Detect Course Code (e.g. SWE 311, CSE-204, BBA 201)
            $courseCode = '';
            if (preg_match('/\b([A-Z]{2,5}\s*[-]?\s*\d{3,4}[A-Z]?)\b/', $line, $cm)) {
                $courseCode = preg_replace('/\s+/', ' ', str_replace('-', ' ', trim($cm[1])));
            }

            // Detect Department (explicit token, or prefix from courseCode, or deptHint)
            $department = $deptHint;
            if (preg_match('/\b(SWE|CSE|BBA|EEE|ENG|English|LLB|ECO)\b/i', $line, $dptM)) {
                $department = strtoupper($dptM[1]) === 'ENGLISH' ? 'English' : strtoupper($dptM[1]);
            } elseif ($department === '' && $courseCode !== '') {
                $department = strtok($courseCode, ' ');
            }
            if ($department === '') {
                $department = 'General';
            }

            // Detect Batch (e.g. Batch 33, 33rd, Sec A)
            $batch = $batchHint;
            if (preg_match('/\b(Batch\s*[-]?\s*\d+(?:\s*\([^)]+\))?|\d{2}(?:st|nd|rd|th)\s*(?:Batch)?(?:\s*Sec\s*[A-Z])?)\b/i', $line, $bm)) {
                $batch = trim($bm[1]);
            }
            if ($batch === '') {
                $batch = 'All Batches';
            }

            // Detect Instructor (Dr./Mr./Ms./Prof. Name)
            $instructor = 'TBA';
            if (preg_match('/\b((?:Dr|Prof|Mr|Ms|Mrs)\.?\s+[A-Z][a-zA-Z]+(?:\s+[A-Z][a-zA-Z]+)?)/', $line, $im)) {
                $instructor = trim($im[1]);
            }

            // Course title: pipe/comma separated or fallback to courseCode
            $courseTitle = $courseCode !== '' ? $courseCode . ' Class' : 'Scheduled Class';
            if (preg_match('/\|([^|]{4,80})\|/', $line, $ctm)) {
                $courseTitle = trim($ctm[1]);
            }

            $entries[] = [
                'room_number'     => $room,
                'building'        => stripos($room, 'lab') !== false ? 'Engineering Wing' : 'Academic Building',
                'room_type'       => stripos($room, 'lab') !== false ? 'lab' : (stripos($room, 'gallery') !== false ? 'seminar' : 'lecture'),
                'capacity'        => stripos($room, 'gallery') !== false ? 80 : 45,
                'day_of_week'     => $dayOnLine,
                'start_time'      => $startTime,
                'end_time'        => $endTime,
                'department'      => $department,
                'batch'           => $batch,
                'course_code'     => $courseCode !== '' ? $courseCode : ($department . ' 100'),
                'course_title'    => $courseTitle,
                'instructor_name' => $instructor,
            ];
        }

        return $entries;
    }

    private function parseTime24(string $raw): string {
        $t = strtoupper(trim(str_replace('.', ':', $raw)));
        $ts = strtotime($t);
        if ($ts === false) {
            return '';
        }
        return date('H:i:00', $ts);
    }

    /**
     * Optional external LLM extraction returning strict JSON array of routine entries.
     */
    private function parseWithExternalAi(string $text, string $deptHint, string $batchHint, string $apiKey, string $provider): array {
        $prompt = "Extract all university class routine entries from the text below into a JSON array.\n"
            . "Each object MUST have: room_number, building, room_type (lecture|lab|seminar), capacity (int), "
            . "day_of_week (Sunday..Saturday), start_time (HH:MM:00 24h), end_time (HH:MM:00 24h), "
            . "department, batch, course_code, course_title, instructor_name.\n"
            . ($deptHint !== '' ? "Default department if omitted: {$deptHint}\n" : '')
            . ($batchHint !== '' ? "Default batch if omitted: {$batchHint}\n" : '')
            . "Return ONLY valid JSON array, no markdown fences.\n\nText:\n" . mb_substr($text, 0, 12000, 'UTF-8');

        $rawJson = null;
        if ($provider === 'openai') {
            $model = defined('AI_MODEL') && AI_MODEL !== '' ? AI_MODEL : 'gpt-4o-mini';
            $resp  = $this->postJson('https://api.openai.com/v1/chat/completions', [
                'model'       => $model,
                'messages'    => [['role' => 'user', 'content' => $prompt]],
                'temperature' => 0.1,
            ], ['Authorization: Bearer ' . $apiKey]);
            $rawJson = $resp['choices'][0]['message']['content'] ?? null;
        } else {
            $model = defined('AI_MODEL') && AI_MODEL !== '' ? AI_MODEL : 'gemini-2.5-flash';
            $url   = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
            $resp  = $this->postJson($url, [
                'contents'         => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['temperature' => 0.1],
            ], []);
            $rawJson = $resp['candidates'][0]['content']['parts'][0]['text'] ?? null;
        }

        if (!is_string($rawJson)) {
            return [];
        }

        $rawJson = preg_replace('/^```(?:json)?|```$/m', '', trim($rawJson));
        $decoded = json_decode(trim($rawJson), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function postJson(string $url, array $payload, array $extraHeaders): ?array {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $extraHeaders),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $code < 200 || $code >= 300) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
