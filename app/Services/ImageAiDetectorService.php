<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

class ImageAiDetectorService
{
    private const AI_SIGNATURES = [
        'midjourney' => 'Midjourney AI Generator',
        'dall-e' => 'OpenAI DALL·E',
        'dall·e' => 'OpenAI DALL·E',
        'openai' => 'OpenAI Image Generator / C2PA',
        'stable diffusion' => 'Stable Diffusion',
        'automatic1111' => 'Stable Diffusion (Automatic1111 WebUI)',
        'comfyui' => 'ComfyUI Workflow Metadata',
        'invokeai' => 'InvokeAI Generator',
        'adobe firefly' => 'Adobe Firefly GenAI',
        'firefly' => 'Adobe Firefly Metadata',
        'imagen' => 'Google Imagen / SynthID',
        'novelai' => 'NovelAI Diffusion',
        'leonardo.ai' => 'Leonardo.ai Generator',
        'c2pa' => 'C2PA Content Credentials (AI/Edited)',
        'trainedalgorithmicmedia' => 'IPTC DigitalSourceType: Trained Algorithmic Media',
        'compositewithalgorithmicmedia' => 'IPTC Composite Algorithmic Media',
        'negative prompt:' => 'Diffusion Prompt Parameters Chunk',
        'cfg scale:' => 'Diffusion Sampler Parameters (CFG Scale)',
        'steps:' => 'Diffusion Sampling Steps Metadata',
    ];

    private const AI_COMMON_RESOLUTIONS = [
        '512x512', '768x768', '1024x1024', '1024x1792', '1792x1024',
        '896x1152', '1152x896', '768x1344', '1344x768', '832x1216', '1216x832',
        '1024x1536', '1536x1024', '2048x2048',
    ];

    public function analyze(UploadedFile $file, array $clientForensics = []): array
    {
        $path = $file->getRealPath();
        $mime = $file->getMimeType() ?: 'image/jpeg';
        $sizeBytes = $file->getSize() ?: 0;
        $rawBinary = file_get_contents($path) ?: '';

        // Read image dimensions safely
        $info = @getimagesize($path);
        $width = $info[0] ?? 0;
        $height = $info[1] ?? 0;
        $resKey = "{$width}x{$height}";

        // 1. Scan raw header / PNG chunks / XMP / C2PA text markers (first 512KB + last 128KB)
        $headSample = strtolower(substr($rawBinary, 0, 524288) . substr($rawBinary, -131072));
        $matchedSignatures = [];
        foreach (self::AI_SIGNATURES as $needle => $label) {
            if (str_contains($headSample, $needle)) {
                $matchedSignatures[$label] = $needle;
            }
        }

        // 2. EXIF inspection (JPEG/TIFF)
        $exifData = [];
        $hasCameraExif = false;
        if (function_exists('exif_read_data') && in_array($mime, ['image/jpeg', 'image/tiff'], true)) {
            $exif = @exif_read_data($path, 'IFD0,EXIF', true);
            if (is_array($exif)) {
                $make = $exif['IFD0']['Make'] ?? null;
                $model = $exif['IFD0']['Model'] ?? null;
                $software = $exif['IFD0']['Software'] ?? null;
                $iso = $exif['EXIF']['ISOSpeedRatings'] ?? null;
                $exposure = $exif['EXIF']['ExposureTime'] ?? null;
                $date = $exif['EXIF']['DateTimeOriginal'] ?? null;

                $exifData = array_filter([
                    'Camera Make' => $make,
                    'Camera Model' => $model,
                    'Software' => $software,
                    'ISO' => is_array($iso) ? implode(',', $iso) : $iso,
                    'Exposure' => $exposure,
                    'DateTimeOriginal' => $date,
                ]);

                if ($make || $model || $exposure || $iso) {
                    $hasCameraExif = true;
                }
            }
        }

        // 3. Resolution & Aspect Ratio check
        $isAiResolution = in_array($resKey, self::AI_COMMON_RESOLUTIONS, true);

        // 4. Client Canvas Forensics (ELA + Noise Uniformity)
        $elaScore = isset($clientForensics['ela_score']) ? max(0, min(100, (int) $clientForensics['ela_score'])) : 35;
        $noiseScore = isset($clientForensics['noise_uniformity']) ? max(0, min(100, (int) $clientForensics['noise_uniformity'])) : 35;

        // Calculate sub-scores
        $signatureScore = count($matchedSignatures) > 0 ? min(98, 70 + count($matchedSignatures) * 14) : 0;
        $metadataScore = 0;
        if (count($matchedSignatures) > 0) {
            $metadataScore = $signatureScore;
        } elseif (!$hasCameraExif && $isAiResolution) {
            $metadataScore = 62;
        } elseif (!$hasCameraExif) {
            $metadataScore = 38;
        } else {
            $metadataScore = 8; // Genuine camera EXIF present
        }

        $visualScore = (int) round(($elaScore * 0.55) + ($noiseScore * 0.45));

        if ($signatureScore > 0) {
            $overall = (int) min(99, round($signatureScore * 0.65 + $visualScore * 0.35));
        } elseif ($hasCameraExif) {
            $overall = (int) max(5, round($visualScore * 0.45 + $metadataScore * 0.55));
        } else {
            $overall = (int) min(92, round($metadataScore * 0.45 + $visualScore * 0.55));
        }

        // Build Turnitin-style Primary Sources / Forensic Indicators
        $primarySources = [];
        if (count($matchedSignatures) > 0) {
            $primarySources[] = [
                'id' => 1,
                'name' => 'Metadata / Chunk AI Terdeteksi: ' . implode(', ', array_keys($matchedSignatures)),
                'type' => 'Generator Signature / C2PA',
                'color' => '#dc2626',
                'percentage' => $signatureScore,
            ];
        }
        if (!$hasCameraExif) {
            $primarySources[] = [
                'id' => 2,
                'name' => 'Tidak Ditemukan EXIF Kamera Asli (Make/Model/ISO kosong)',
                'type' => 'Metadata Forensics',
                'color' => '#c026d3',
                'percentage' => $isAiResolution ? 35 : 22,
            ];
        }
        if ($isAiResolution) {
            $primarySources[] = [
                'id' => 3,
                'name' => "Resolusi Standar Generator AI ({$resKey} px)",
                'type' => 'Resolution Pattern',
                'color' => '#7c3aed',
                'percentage' => 25,
            ];
        }
        if ($elaScore >= 40) {
            $primarySources[] = [
                'id' => 4,
                'name' => "Anomali Error Level Analysis / Kompresi Seragam (Skor {$elaScore}%)",
                'type' => 'Visual ELA Forensics',
                'color' => '#0d9488',
                'percentage' => (int) round($elaScore * 0.45),
            ];
        }
        if ($noiseScore >= 40) {
            $primarySources[] = [
                'id' => 5,
                'name' => "Keseragaman Noise & Tekstur Frekuensi Tinggi (Skor {$noiseScore}%)",
                'type' => 'Frequency / Noise Analysis',
                'color' => '#16a34a',
                'percentage' => (int) round($noiseScore * 0.4),
            ];
        }

        if (empty($primarySources)) {
            $primarySources[] = [
                'id' => 1,
                'name' => 'Karakteristik Foto Kamera / Non-AI Dominan',
                'type' => 'Authenticity Signal',
                'color' => '#16a34a',
                'percentage' => max(5, $overall),
            ];
        }

        return [
            'overall_ai_score' => $overall,
            'metadata_score' => $metadataScore,
            'visual_score' => $visualScore,
            'dimensions' => $resKey,
            'mime' => $mime,
            'size_kb' => round($sizeBytes / 1024, 1),
            'has_camera_exif' => $hasCameraExif,
            'exif_data' => $exifData,
            'matched_signatures' => array_keys($matchedSignatures),
            'is_ai_resolution' => $isAiResolution,
            'ela_score' => $elaScore,
            'noise_uniformity' => $noiseScore,
            'primary_sources' => $primarySources,
        ];
    }
}
