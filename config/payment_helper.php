<?php
// Lokasi file: config/payment_helper.php

if (!function_exists('cp_payment_method_label')) {
    function cp_payment_method_label(?string $method): string
    {
        return match ($method) {
            'cod'      => 'Tunai / COD',
            'transfer' => 'Transfer Bank',
            'ewallet'  => 'E-Wallet / QRIS',
            default    => 'Belum Dipilih',
        };
    }
}

if (!function_exists('cp_payment_status_label')) {
    function cp_payment_status_label(?string $status): string
    {
        return match ($status) {
            'paid'     => 'Lunas',
            'pending'  => 'Menunggu Verifikasi',
            'rejected' => 'Ditolak / Upload Ulang',
            default    => 'Belum Dibayar',
        };
    }
}

if (!function_exists('cp_payment_status_badge')) {
    function cp_payment_status_badge(?string $status): string
    {
        $cls = match ($status) {
            'paid'     => 'cp-pay-paid',
            'pending'  => 'cp-pay-pending',
            'rejected' => 'cp-pay-unpaid',
            default    => 'cp-pay-unpaid',
        };
        $label = htmlspecialchars(cp_payment_status_label($status), ENT_QUOTES, 'UTF-8');
        return '<span class="cp-pay-badge ' . $cls . '">' . $label . '</span>';
    }
}

if (!function_exists('cp_get_payment_by_order')) {
    function cp_get_payment_by_order(mysqli $conn, int $orderId): ?array
    {
        $stmt = mysqli_prepare($conn, "
            SELECT *
            FROM payments
            WHERE order_id = ?
            ORDER BY id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        mysqli_stmt_bind_param($stmt, "i", $orderId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}

if (!function_exists('cp_delete_payment_proof')) {
    function cp_delete_payment_proof(?string $filename): void
    {
        if (empty($filename)) {
            return;
        }
        $safeName = basename($filename);
        $path = __DIR__ . '/../assets/uploads/payments/' . $safeName;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

if (!function_exists('cp_upload_payment_proof')) {
    function cp_upload_payment_proof(array $file, int $orderId): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File bukti pembayaran wajib diunggah atau upload gagal.'];
        }

        $maxBytes = 2 * 1024 * 1024; // Maksimal 2 MB
        if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > $maxBytes) {
            return ['ok' => false, 'error' => 'Ukuran bukti pembayaran maksimal 2 MB.'];
        }

        $tmpName = $file['tmp_name'] ?? '';
        $imgInfo = @getimagesize($tmpName);
        if ($imgInfo === false) {
            return ['ok' => false, 'error' => 'File harus berupa gambar yang valid (JPG, PNG, atau WEBP).'];
        }

        $ext = match ($imgInfo[2] ?? 0) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_WEBP => 'webp',
            default        => '',
        };

        if ($ext === '') {
            return ['ok' => false, 'error' => 'Format gambar yang didukung hanya JPG, PNG, dan WEBP.'];
        }

        $uploadDir = __DIR__ . '/../assets/uploads/payments';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            return ['ok' => false, 'error' => 'Gagal membuat folder penyimpanan bukti pembayaran.'];
        }

        $filename = 'pay_' . $orderId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $targetPath = $uploadDir . '/' . $filename;

        if (!move_uploaded_file($tmpName, $targetPath)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan file bukti pembayaran ke folder upload.'];
        }

        return ['ok' => true, 'filename' => $filename];
    }
}

if (!function_exists('cp_upsert_payment')) {
    function cp_upsert_payment(
        mysqli $conn,
        int $orderId,
        int $userId,
        string $method,
        float $amount,
        string $status,
        ?string $paymentProof = null,
        ?string $notes = null,
        ?int $verifiedBy = null
    ): bool {
        $allowedMethods  = ['transfer', 'ewallet', 'cod'];
        $allowedStatuses = ['unpaid', 'pending', 'paid', 'rejected'];

        if (!in_array($method, $allowedMethods, true)) {
            $method = 'transfer';
        }
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'unpaid';
        }

        $existing = cp_get_payment_by_order($conn, $orderId);

        if ($existing) {
            $payId      = (int) $existing['id'];
            $oldProof   = $existing['payment_proof'] ?? null;
            $finalProof = ($paymentProof !== null && $paymentProof !== '') ? $paymentProof : $oldProof;
            $finalNotes = ($notes !== null) ? $notes : ($existing['notes'] ?? null);
            $finalVerBy = ($verifiedBy !== null) ? $verifiedBy : ($existing['verified_by'] ?? null);

            if ($status === 'paid') {
                $paidAt = !empty($existing['paid_at']) ? $existing['paid_at'] : date('Y-m-d H:i:s');
            } else {
                $paidAt = null;
            }

            $stmt = mysqli_prepare($conn, "
                UPDATE payments
                SET user_id = ?,
                    payment_method = ?,
                    amount = ?,
                    payment_proof = ?,
                    payment_status = ?,
                    notes = ?,
                    verified_by = ?,
                    paid_at = ?
                WHERE id = ?
            ");
            if (!$stmt) {
                return false;
            }

            mysqli_stmt_bind_param(
                $stmt,
                "isdsssisi",
                $userId,
                $method,
                $amount,
                $finalProof,
                $status,
                $finalNotes,
                $finalVerBy,
                $paidAt,
                $payId
            );
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($ok && $paymentProof !== null && $paymentProof !== '' && !empty($oldProof) && $oldProof !== $paymentProof) {
                cp_delete_payment_proof($oldProof);
            }

            return $ok;
        }

        $paidAt = ($status === 'paid') ? date('Y-m-d H:i:s') : null;
        $stmt = mysqli_prepare($conn, "
            INSERT INTO payments (
                order_id,
                user_id,
                amount,
                payment_method,
                payment_status,
                payment_proof,
                notes,
                verified_by,
                paid_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param(
            $stmt,
            "iidssssis",
            $orderId,
            $userId,
            $amount,
            $method,
            $status,
            $paymentProof,
            $notes,
            $verifiedBy,
            $paidAt
        );
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}