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
 * CampusAssistant — University AI Assistant for DeskShare.
 *
 * Helps students and campus users with university-related problems:
 * exam prep, CGPA & credit planning, thesis/FYP, coding & assignments,
 * attendance/faculty emails, stress/time management, internships/CV,
 * and DeskShare study space recommendations.
 *
 * Supports optional external LLM (Gemini or OpenAI-compatible) when
 * AI_API_KEY is configured in includes/config.php, and always falls back
 * to a rich built-in university problem-solving engine.
 */
class CampusAssistant {

    /**
     * Maximum number of messages kept in session conversation history.
     */
    private const MAX_HISTORY = 16;

    /**
     * Generate an assistant reply for the given user message.
     *
     * @param string     $message User input message.
     * @param array      $history Previous conversation turns [['role' => 'user'|'assistant', 'content' => '...'], ...].
     * @param array|null $user    Optional logged-in user context ['id', 'name', 'role'].
     * @return array{reply: string, mode: string, suggestions: array<int, string>}
     */
    public function reply(string $message, array $history = [], ?array $user = null): array {
        $clean = trim($message);
        if ($clean === '') {
            return [
                'reply'       => "Please type a university-related question or problem so I can help you.",
                'mode'        => 'built-in',
                'suggestions' => $this->defaultSuggestions(),
            ];
        }

        $spacesContext = $this->getLiveSpacesContext();

        // Try external LLM if configured
        $apiKey   = defined('AI_API_KEY') ? trim((string) AI_API_KEY) : '';
        $provider = defined('AI_PROVIDER') ? strtolower(trim((string) AI_PROVIDER)) : 'gemini';

        if ($apiKey !== '' && function_exists('curl_init')) {
            $systemPrompt = $this->buildSystemPrompt($user, $spacesContext);
            $llmReply = ($provider === 'openai')
                ? $this->callOpenAI($apiKey, $systemPrompt, $history, $clean)
                : $this->callGemini($apiKey, $systemPrompt, $history, $clean);

            if ($llmReply !== null && trim($llmReply) !== '') {
                return [
                    'reply'       => trim($llmReply),
                    'mode'        => $provider,
                    'suggestions' => $this->contextualSuggestions($clean),
                ];
            }
        }

        // Built-in University Problem-Solving Engine (always available)
        return [
            'reply'       => $this->generateBuiltInReply($clean, $user, $spacesContext),
            'mode'        => 'built-in',
            'suggestions' => $this->contextualSuggestions($clean),
        ];
    }

    /**
     * Trim conversation history to a safe window.
     *
     * @param array $history
     * @return array
     */
    public static function trimHistory(array $history): array {
        if (count($history) <= self::MAX_HISTORY) {
            return array_values($history);
        }
        return array_slice($history, -self::MAX_HISTORY);
    }

    /**
     * Build the system prompt for external LLM providers.
     */
    private function buildSystemPrompt(?array $user, array $spacesContext): string {
        $userLine = $user && !empty($user['name'])
            ? "The user is logged in as {$user['name']} (role: " . ($user['role'] ?? 'student') . ")."
            : "The user is a campus visitor/student.";

        $spaceLines = "No live space data available.";
        if (!empty($spacesContext)) {
            $names = array_map(static function ($s) {
                return "{$s['name']} ({$s['type']}, capacity {$s['capacity']})";
            }, array_slice($spacesContext, 0, 6));
            $spaceLines = implode('; ', $names);
        }

        return "You are Campus AI, the friendly university assistant inside DeskShare (Department of Software Engineering, Metropolitan University, Sylhet).\n"
            . "{$userLine}\n"
            . "Help students with any university-related problems: exam preparation, CGPA & credit planning, retake/improvement strategy, assignments & coding doubts, thesis/FYP proposals, attendance & professor email drafts, time management, stress/burnout, internships/CVs, and recommending DeskShare study spaces.\n"
            . "If the user writes in Bengali or Banglish/Sylheti, reply warmly in clear, helpful English or simple mixed Bengali-English matching their tone.\n"
            . "Keep answers concise, structured with bullet points, and practical.\n"
            . "Available DeskShare study spaces right now: {$spaceLines}";
    }

    /**
     * Fetch active DeskShare study spaces for live recommendations.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getLiveSpacesContext(): array {
        try {
            if (!class_exists('Database')) {
                return [];
            }
            $pdo = Database::getInstance();
            $stmt = $pdo->query(
                "SELECT id, name, type, capacity, equipment FROM spaces WHERE status = 'active' ORDER BY name ASC LIMIT 8"
            );
            return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Call Google Gemini generateContent API via cURL.
     */
    private function callGemini(string $apiKey, string $systemPrompt, array $history, string $message): ?string {
        $model = defined('AI_MODEL') && AI_MODEL !== '' ? AI_MODEL : 'gemini-2.5-flash';
        $url   = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);

        $contents = [];
        foreach (array_slice($history, -10) as $turn) {
            if (empty($turn['content']) || empty($turn['role'])) {
                continue;
            }
            $contents[] = [
                'role'  => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) $turn['content']]],
            ];
        }
        $contents[] = [
            'role'  => 'user',
            'parts' => [['text' => $message]],
        ];

        $payload = json_encode([
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents'         => $contents,
            'generationConfig' => [
                'temperature'     => 0.6,
                'maxOutputTokens' => 700,
            ],
        ]);

        $resp = $this->httpPostJson($url, $payload, []);
        if (!$resp) {
            return null;
        }
        return $resp['candidates'][0]['content']['parts'][0]['text'] ?? null;
    }

    /**
     * Call OpenAI-compatible Chat Completions API via cURL.
     */
    private function callOpenAI(string $apiKey, string $systemPrompt, array $history, string $message): ?string {
        $model = defined('AI_MODEL') && AI_MODEL !== '' ? AI_MODEL : 'gpt-4o-mini';
        $url   = defined('AI_ENDPOINT') && AI_ENDPOINT !== '' ? AI_ENDPOINT : 'https://api.openai.com/v1/chat/completions';

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach (array_slice($history, -10) as $turn) {
            if (empty($turn['content']) || empty($turn['role'])) {
                continue;
            }
            $messages[] = [
                'role'    => $turn['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => (string) $turn['content'],
            ];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $payload = json_encode([
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => 0.6,
            'max_tokens'  => 700,
        ]);

        $resp = $this->httpPostJson($url, $payload, [
            'Authorization: Bearer ' . $apiKey,
        ]);
        if (!$resp) {
            return null;
        }
        return $resp['choices'][0]['message']['content'] ?? null;
    }

    /**
     * Execute a short-timeout JSON POST request via cURL.
     */
    private function httpPostJson(string $url, string $jsonPayload, array $extraHeaders): ?array {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonPayload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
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

    /**
     * Built-in university problem-solving engine (works offline/without API keys).
     */
    private function generateBuiltInReply(string $message, ?array $user, array $spacesContext): string {
        $q = mb_strtolower($message, 'UTF-8');
        $firstName = ($user && !empty($user['name'])) ? explode(' ', trim($user['name']))[0] : 'there';

        // 1. Greeting
        if (preg_match('/^(hi|hello|hey|assalamu|salam|hlw|kemon|howdy)\b/u', $q) && mb_strlen($q) < 40) {
            return "Hello {$firstName}! I'm **Campus AI**, your university assistant on DeskShare.\n\n"
                . "You can ask me about any university problem, such as:\n"
                . "- **Exam & Study Plans** (midterms, finals, routine, active recall)\n"
                . "- **CGPA & Credits** (GPA calculation, retakes, improvement strategy)\n"
                . "- **Projects, Thesis & Coding** (FYP ideas, debugging, Git/SRS)\n"
                . "- **Attendance & Faculty Emails** (leave/extension email templates)\n"
                . "- **Stress & Time Management** (burnout, focus, procrastination)\n"
                . "- **DeskShare Spaces** (finding & booking the right study room)\n\n"
                . "What university problem are you dealing with today?";
        }

        // 2. DeskShare / Study Space / Room Booking
        if ($this->matchesAny($q, ['book', 'space', 'desk', 'room', 'pod', 'lab', 'library', 'study place', 'seat', 'kothay porbo', 'reserve', 'cancel'])) {
            $spaceHint = '';
            if (!empty($spacesContext)) {
                $spaceHint = "\n**Available spaces on DeskShare right now:**\n";
                foreach (array_slice($spacesContext, 0, 4) as $sp) {
                    $equip = !empty($sp['equipment']) ? " — {$sp['equipment']}" : '';
                    $spaceHint .= "- **{$sp['name']}** ({$sp['type']}, {$sp['capacity']} seats{$equip})\n";
                }
            }
            return "Here is how to pick and book the best campus study space on **DeskShare**:\n\n"
                . "1. **Solo deep focus / exam prep:** Choose a **Quiet Pod** or **Solo Desk**.\n"
                . "2. **Group assignment / project discussion:** Pick a **Group Study Room** or **Meeting Room**.\n"
                . "3. **Coding / software lab work:** Book a **Lab Desk**.\n\n"
                . "To reserve: go to **Spaces** → select a space → pick your date & time slot → click **Book**.\n"
                . "Need to cancel? Open your **Dashboard** and cancel before the slot starts so another student can use it.\n"
                . $spaceHint;
        }

        // 3. CGPA / GPA / Grades / Retake / Drop
        if ($this->matchesAny($q, ['cgpa', 'gpa', 'grade', 'retake', 'improve', 'credit', 'semester', 'fail', 'f grade', 'probation', 'result'])) {
            return "**CGPA & Academic Recovery Plan:**\n\n"
                . "1. **Know the formula:**\n"
                . "   `Semester GPA = Sum(Course Credit × Grade Point) / Total Credits`\n"
                . "   `CGPA = Sum(All Earned Credits × Grade Points) / Total Attempted Credits`\n"
                . "2. **Retake / Improvement Strategy:**\n"
                . "   - Prioritize **high-credit courses (3.0 or 4.0 credits)** where you scored **C, D, or F** — improving a 3-credit F/D boosts CGPA much faster than a 1-credit lab.\n"
                . "   - Don't overload retakes with heavy new core courses in the same term; pair 1 retake with lighter electives.\n"
                . "3. **Target Setting:**\n"
                . "   - If your CGPA is below target, aim for **3.50+ in the next two semesters** by locking in 100% of quiz, assignment, and attendance marks (usually 30–40% of total grade before the final).\n\n"
                . "Tell me your current CGPA, completed credits, and upcoming semester credits if you want me to calculate what GPA you need next!";
        }

        // 4. Exam / Midterm / Final / Study Routine
        if ($this->matchesAny($q, ['exam', 'midterm', 'mid', 'final', 'porikkha', 'quiz', 'study', 'routine', 'syllabus', 'memorize', 'prepare', 'revision'])) {
            return "**Smart University Exam Prep Strategy:**\n\n"
                . "1. **Triage the Syllabus (80/20 Rule):**\n"
                . "   - Split topics into **Must-Know (past papers / repeated lectures)**, **Medium**, and **Low-weight**.\n"
                . "   - Master the Must-Know 70% first before touching edge topics.\n"
                . "2. **Active Recall > Passive Reading:**\n"
                . "   - Close your slides after 25 minutes and write down everything you remember, or solve 2 past questions.\n"
                . "3. **Daily 3-Block Study Routine:**\n"
                . "   - **Block 1 (Morning/Fresh):** Hardest analytical/math/coding topic (90 min).\n"
                . "   - **Block 2 (Afternoon):** Past question solving & weak areas (90 min).\n"
                . "   - **Block 3 (Night):** Light flashcard/summary review (45 min) — then sleep 7+ hours so memory consolidates.\n\n"
                . "Want a custom day-by-day plan? Tell me **how many days are left** and **which subjects** you have!";
        }

        // 5. Thesis / FYP / Research / Project Idea
        if ($this->matchesAny($q, ['thesis', 'fyp', 'final year', 'research', 'paper', 'supervisor', 'proposal', 'capstone', 'defense', 'viva'])) {
            return "**Thesis / Final Year Project (FYP) Roadmap:**\n\n"
                . "1. **Pick a Scoped, Solvable Topic:**\n"
                . "   - Choose something with a clear dataset/API or local campus/industry problem (e.g., smart campus scheduling, Bangla NLP, healthcare triage, IoT energy monitoring).\n"
                . "2. **Literature Review (First 2 Weeks):**\n"
                . "   - Read 8–12 recent papers (2022–2026) from IEEE/ACM/arXiv and track each in a table: *Problem | Method | Dataset | Limitation*.\n"
                . "3. **Supervisor Alignment:**\n"
                . "   - Bring **2–3 concrete 1-page mini-proposals** to your supervisor instead of asking \"give me a topic\" — it gets approved 3x faster.\n"
                . "4. **Defense / Viva Tip:**\n"
                . "   - Know *why* you chose your method over alternatives, your evaluation metrics, and your system's limitations.\n\n"
                . "What is your department or area of interest (e.g., Web/SWE, AI/ML, IoT, Security)? I can suggest specific project topics!";
        }

        // 6. Coding / Assignment / Bug / Git / Software Engineering
        if ($this->matchesAny($q, ['code', 'coding', 'bug', 'error', 'assignment', 'project', 'php', 'java', 'python', 'c++', 'sql', 'database', 'git', 'github', 'debug', 'oop', 'dsa'])) {
            return "**Debugging & Assignment Survival Guide:**\n\n"
                . "1. **Isolate the Problem:**\n"
                . "   - Reproduce the bug with the **smallest possible input**, then check exact error logs/stack traces rather than guessing.\n"
                . "2. **Break Assignments into 4 Checkpoints:**\n"
                . "   - *Step 1:* Understand input/output & edge cases.\n"
                . "   - *Step 2:* Write a working brute-force or minimal prototype first.\n"
                . "   - *Step 3:* Test edge cases (empty input, duplicates, boundary values).\n"
                . "   - *Step 4:* Clean up code, comments, and README before committing to Git.\n"
                . "3. **Team Git Rule:**\n"
                . "   - Never push broken code to `main`; use feature branches and pull before starting work.\n\n"
                . "Paste your specific error message or describe the assignment requirement if you want step-by-step help!";
        }

        // 7. Attendance / Professor Email / Extension / Makeup
        if ($this->matchesAny($q, ['attendance', 'absent', 'miss', 'extension', 'deadline', 'email', 'sir', 'madam', 'professor', 'teacher', 'faculty', 'makeup', 'leave'])) {
            return "**Attendance & Faculty Communication Template:**\n\n"
                . "If you missed a class, quiz, or need a short deadline extension, message your course teacher **early and professionally**:\n\n"
                . "> **Subject:** Request Regarding [Course Code] – [Your Student ID]\n"
                . ">\n"
                . "> Dear [Sir/Madam/Professor Name],\n"
                . "> I am [Your Name] (ID: [Your ID]) from Section [X] of [Course Name]. Due to [brief honest reason, e.g., medical issue / family emergency], I was unable to attend/submit [class/assignment] on [date].\n"
                . "> I have attached supporting documents (if applicable) and will catch up on all missed material. Would it be possible to [grant a 24-hour extension / allow a makeup quiz]?\n"
                . "> Thank you for your time and consideration.\n"
                . "> Sincerely, [Your Name]\n\n"
                . "**Tip:** Keep attendance above your university's minimum threshold (usually 75–80%) by tracking absences in a simple note from week 1.";
        }

        // 8. Stress / Burnout / Procrastination / Time Management
        if ($this->matchesAny($q, ['stress', 'tired', 'burnout', 'depress', 'anxious', 'focus', 'procrastinat', 'time', 'lazy', 'overwhelm', 'sleep', 'tension', 'bhoy'])) {
            return "**Handling University Stress & Overwhelm:**\n\n"
                . "First, take a breath — almost every university student hits a wall mid-semester. Here is how to reset today:\n\n"
                . "1. **Brain Dump & Shrink:**\n"
                . "   - Write every pending task on paper, then circle **only ONE** task you can finish in the next **25 minutes**.\n"
                . "2. **The 10-Minute Rule:**\n"
                . "   - Tell yourself you only have to work for 10 minutes. Starting is 80% of the battle.\n"
                . "3. **Protect Your Baseline:**\n"
                . "   - Don't sacrifice sleep all week — 6.5–7.5 hours of sleep + a 20-minute walk beats 4 hours of exhausted staring at notes.\n"
                . "4. **Change Your Environment:**\n"
                . "   - Studying in bed signals sleep to your brain. Book a **Quiet Pod** on DeskShare for 1–2 hours to switch into focus mode.\n\n"
                . "If things feel heavy for more than a couple of weeks, please also reach out to your advisor, a trusted friend, or campus counseling.";
        }

        // 9. Internship / CV / Career / Skill
        if ($this->matchesAny($q, ['intern', 'job', 'cv', 'resume', 'career', 'interview', 'portfolio', 'linkedin', 'skill'])) {
            return "**University Career & Internship Checklist:**\n\n"
                . "1. **1-Page Clean CV:**\n"
                . "   - Sections: *Education (CGPA if strong) → Technical Skills → 2–3 Real Projects (with GitHub/live links) → Experience/Leadership*.\n"
                . "2. **Show Proof of Work:**\n"
                . "   - Employers care most about **2–3 well-documented projects** (like DeskShare!) with clear READMEs, screenshots, and deployed/working demos.\n"
                . "3. **Interview Prep:**\n"
                . "   - Practice explaining your project architecture, database schema, and 1 tough bug you fixed in under 2 minutes.\n\n"
                . "Want help reviewing your target role (e.g., Backend, Frontend, QA, Data)? Tell me what year you're in!";
        }

        // 10. General fallback for any other university question
        return "I'm here to help with your university problem, {$firstName}!\n\n"
            . "To give you the most specific advice on *\"" . $this->truncate($message, 80) . "\"*, could you share a tiny bit more context?\n\n"
            . "- **Which area is this about?** (e.g., exam prep, CGPA/retake, coding assignment, thesis/FYP, attendance/faculty email, or DeskShare booking)\n"
            . "- **What is your deadline or main blocker?**\n\n"
            . "You can also tap one of the quick topics below to get an instant structured plan.";
    }

    private function matchesAny(string $haystack, array $needles): bool {
        foreach ($needles as $needle) {
            if (mb_strpos($haystack, $needle, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }

    private function truncate(string $text, int $limit): string {
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }
        return mb_substr($text, 0, $limit - 1, 'UTF-8') . '…';
    }

    /**
     * Default quick-action prompt suggestions.
     *
     * @return array<int, string>
     */
    public function defaultSuggestions(): array {
        return [
            'Make a 5-day exam study plan',
            'How can I improve my CGPA?',
            'Suggest a Final Year Project idea',
            'Which DeskShare space should I book?',
        ];
    }

    /**
     * Contextual follow-up suggestions based on the user's topic.
     *
     * @return array<int, string>
     */
    private function contextualSuggestions(string $message): array {
        $q = mb_strtolower($message, 'UTF-8');
        if ($this->matchesAny($q, ['exam', 'study', 'mid', 'final', 'quiz'])) {
            return [
                'How do I avoid forgetting what I studied?',
                'Which DeskShare space is best for exam prep?',
                'How to handle back-to-back exams?',
            ];
        }
        if ($this->matchesAny($q, ['cgpa', 'gpa', 'retake', 'grade'])) {
            return [
                'Should I retake a 3-credit C or a 1-credit D?',
                'How to balance retakes with new courses?',
                'Make a study routine to hit 3.5+ GPA',
            ];
        }
        if ($this->matchesAny($q, ['thesis', 'fyp', 'research', 'project', 'code'])) {
            return [
                'How to write a 1-page thesis proposal?',
                'How to structure a software engineering project?',
                'Book a group room for project work',
            ];
        }
        return $this->defaultSuggestions();
    }
}
