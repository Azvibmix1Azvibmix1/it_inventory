<?php

/**
 * صفحة الضحك 😂 داخل مجموعة الإدارة: صور العيال، تعليق لكل صورة،
 * زر ضحك بعدّاد، وحذف. للمشرف العام فقط (isSuperAdmin)، والصور
 * محفوظة خارج public في storage/fun/ وتُعرض عبر photo() بعد التحقق.
 */
class FunController extends Controller
{
    private const MAX_FILES = 20;
    private const MAX_BYTES = 5 * 1024 * 1024; // 5MB للصورة الوحدة

    private ?FunPhoto $model = null;

    private function funModel(): FunPhoto
    {
        if ($this->model === null) {
            $this->model = new FunPhoto();
        }
        return $this->model;
    }

    /** الصفحة للمشرف العام فقط؛ غيره يرجع للوحة التحكم */
    private function guard(): void
    {
        $this->requireLogin();
        if (!function_exists('isSuperAdmin') || !isSuperAdmin()) {
            flash('access_denied', t('fun_no_access'), 'alert alert-warning');
            redirect('index.php?page=dashboard/index');
            exit;
        }
    }

    private function storageDir(): string
    {
        return dirname(APPROOT) . '/storage/fun/';
    }

    /** مسار آمن لملف صورة من اسمه المخزن (اسم بسيط بدون مسارات) */
    private function resolvePath(string $filename): ?string
    {
        $base = basename(str_replace('\\', '/', trim($filename)));
        if ($base === '' || $base === '.' || $base === '..' || $base !== trim($filename)) {
            return null;
        }
        return $this->storageDir() . $base;
    }

    public function index()
    {
        $this->guard();

        $photos = $this->funModel()->all();
        $laughed = is_array($_SESSION['fun_laughed'] ?? null) ? $_SESSION['fun_laughed'] : [];

        $totalLaughs = 0;
        foreach ($photos as $p) {
            $totalLaughs += (int)($p->laughs ?? 0);
        }

        $this->view('fun/index', [
            'photos'      => $photos,
            'laughed'     => $laughed,
            'totalLaughs' => $totalLaughs,
        ]);
    }

    public function upload()
    {
        $this->guard();

        // تجاوز post_max_size يفرّغ $_POST و$_FILES بالكامل، فنسمّي المشكلة باسمها
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            && empty($_POST) && empty($_FILES)
            && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            flash('fun_msg', t('fun_upload_too_big'), 'alert alert-danger');
            redirect('index.php?page=fun/index');
            return;
        }

        verify_csrf('index.php?page=fun/index');

        $files = $_FILES['photos'] ?? null;
        if (!is_array($files) || !isset($files['tmp_name'])) {
            flash('fun_msg', t('fun_pick_photo'), 'alert alert-warning');
            redirect('index.php?page=fun/index');
            return;
        }

        $tmpNames = is_array($files['tmp_name']) ? $files['tmp_name'] : [$files['tmp_name']];
        $errors   = is_array($files['error'] ?? null) ? $files['error'] : [($files['error'] ?? UPLOAD_ERR_NO_FILE)];
        $sizes    = is_array($files['size'] ?? null) ? $files['size'] : [($files['size'] ?? 0)];
        $names    = is_array($files['name'] ?? null) ? $files['name'] : [($files['name'] ?? '')];
        $captions = is_array($_POST['captions'] ?? null) ? $_POST['captions'] : [];
        $oneCaption = mb_substr(trim((string)($_POST['caption'] ?? '')), 0, 255);

        $mimeMap = [
            'image/png'  => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
        ];

        // نتحقق من الكل قبل ما نحفظ أي صورة، عشان ما ينحفظ نص الشغل
        $uploads = [];
        foreach ($tmpNames as $i => $tmpPath) {
            $err = (int)($errors[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $fileName = basename((string)($names[$i] ?? '')) ?: ('#' . ((int)$i + 1));
            $size = (int)($sizes[$i] ?? 0);
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || $size > self::MAX_BYTES) {
                flash('fun_msg', t('fun_photo_too_large', ['file' => $fileName]), 'alert alert-danger');
                redirect('index.php?page=fun/index');
                return;
            }
            $tmpPath = (string)$tmpPath;
            if ($err !== UPLOAD_ERR_OK || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
                flash('fun_msg', t('fun_photo_invalid', ['file' => $fileName]), 'alert alert-danger');
                redirect('index.php?page=fun/index');
                return;
            }
            $info = @getimagesize($tmpPath);
            $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
            if (!isset($mimeMap[$mime])) {
                flash('fun_msg', t('fun_photo_invalid', ['file' => $fileName]), 'alert alert-danger');
                redirect('index.php?page=fun/index');
                return;
            }
            $caption = isset($captions[$i])
                ? mb_substr(trim((string)$captions[$i]), 0, 255)
                : $oneCaption;
            $uploads[] = ['tmp' => $tmpPath, 'ext' => $mimeMap[$mime], 'caption' => $caption];
        }

        if (empty($uploads)) {
            flash('fun_msg', t('fun_pick_photo'), 'alert alert-warning');
            redirect('index.php?page=fun/index');
            return;
        }
        if (count($uploads) > self::MAX_FILES) {
            flash('fun_msg', t('fun_too_many', ['max' => self::MAX_FILES]), 'alert alert-warning');
            redirect('index.php?page=fun/index');
            return;
        }

        $dir = $this->storageDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $saved = 0;
        foreach ($uploads as $up) {
            $stored = 'fun_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $up['ext'];
            if (!move_uploaded_file($up['tmp'], $dir . $stored)) {
                continue;
            }
            try {
                $this->funModel()->create($stored, $up['caption'], (int)($_SESSION['user_id'] ?? 0) ?: null);
                $saved++;
            } catch (Throwable $e) {
                error_log('[FunController::upload] ' . $e->getMessage());
                @unlink($dir . $stored);
            }
        }

        if ($saved > 0) {
            flash('fun_msg', t('fun_uploaded', ['count' => $saved]), 'alert alert-success');
        } else {
            flash('fun_msg', t('fun_upload_failed'), 'alert alert-danger');
        }
        redirect('index.php?page=fun/index');
    }

    public function delete()
    {
        $this->guard();
        verify_csrf('index.php?page=fun/index');

        $id = (int)($_POST['id'] ?? 0);
        $photo = $this->funModel()->find($id);
        if (!$photo) {
            flash('fun_msg', t('fun_not_found'), 'alert alert-warning');
            redirect('index.php?page=fun/index');
            return;
        }

        $full = $this->resolvePath((string)($photo->filename ?? ''));
        if ($this->funModel()->delete($id)) {
            if ($full !== null && is_file($full)) {
                @unlink($full);
            }
            unset($_SESSION['fun_laughed'][$id]);
            flash('fun_msg', t('fun_deleted'), 'alert alert-success');
        } else {
            flash('fun_msg', t('fun_delete_failed'), 'alert alert-danger');
        }
        redirect('index.php?page=fun/index');
    }

    /** زر الضحك: ضغطة تضحك، وضغطة ثانية تلغي ضحكتك (بالجلسة) */
    public function laugh()
    {
        $this->guard();
        verify_csrf('index.php?page=fun/index');

        $id = (int)($_POST['id'] ?? 0);
        if (!$this->funModel()->find($id)) {
            flash('fun_msg', t('fun_not_found'), 'alert alert-warning');
            redirect('index.php?page=fun/index');
            return;
        }

        if (!is_array($_SESSION['fun_laughed'] ?? null)) {
            $_SESSION['fun_laughed'] = [];
        }
        if (!empty($_SESSION['fun_laughed'][$id])) {
            unset($_SESSION['fun_laughed'][$id]);
            $this->funModel()->changeLaughs($id, -1);
        } else {
            $_SESSION['fun_laughed'][$id] = 1;
            $this->funModel()->changeLaughs($id, 1);
        }
        redirect('index.php?page=fun/index#fun-photo-' . $id);
    }

    /** تقديم الصورة عبر الكنترولر فقط: دخول + مشرف عام، والملف خارج public */
    public function photo()
    {
        if (empty($_SESSION['user_id']) || !function_exists('isSuperAdmin') || !isSuperAdmin()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Forbidden';
            return;
        }

        $id = (int)($_GET['id'] ?? 0);
        $photo = $this->funModel()->find($id);
        $full = $photo ? $this->resolvePath((string)($photo->filename ?? '')) : null;
        if ($full === null || !is_file($full)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Not found';
            return;
        }

        $info = @getimagesize($full);
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Not found';
            return;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($full));
        header('Content-Disposition: inline; filename="' . basename($full) . '"');
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($full);
        exit;
    }
}
