package com.workforce.reporting.pilot;

import android.Manifest;
import android.app.Dialog;
import android.graphics.Color;
import android.os.Handler;
import android.os.Looper;
import android.util.Base64;
import android.view.Gravity;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.widget.FrameLayout;
import android.widget.TextView;
import androidx.camera.core.CameraSelector;
import androidx.camera.core.Preview;
import androidx.camera.lifecycle.ProcessCameraProvider;
import androidx.camera.video.FallbackStrategy;
import androidx.camera.video.FileOutputOptions;
import androidx.camera.video.Quality;
import androidx.camera.video.QualitySelector;
import androidx.camera.video.Recorder;
import androidx.camera.video.Recording;
import androidx.camera.video.VideoCapture;
import androidx.camera.video.VideoRecordEvent;
import androidx.camera.view.PreviewView;
import androidx.core.content.ContextCompat;
import com.getcapacitor.JSObject;
import com.getcapacitor.PermissionState;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;
import com.google.common.util.concurrent.ListenableFuture;
import java.io.File;
import java.io.RandomAccessFile;
import java.util.Locale;
import java.util.UUID;

/** CameraX owns device compatibility/orientation; Stop hands the private clip directly to the composer. */
@CapacitorPlugin(name = "WorkforceVideo", permissions = {
    @Permission(alias = "camera", strings = Manifest.permission.CAMERA),
    @Permission(alias = "microphone", strings = Manifest.permission.RECORD_AUDIO)
})
public class WorkforceVideoPlugin extends Plugin {
    private static final long MAX_BYTES = 50L * 1024 * 1024;
    private final Handler main = new Handler(Looper.getMainLooper());
    private PluginCall pending;
    private String sessionId;
    private String token;
    private File clip;
    private Dialog dialog;
    private ProcessCameraProvider provider;
    private Recording recording;
    private boolean closing;

    private boolean trusted() {
        return TrustedOrigin.employee(getBridge().getServerUrl(), getBridge().getWebView().getUrl());
    }

    @PluginMethod public void capture(PluginCall call) {
        main.post(() -> {
            if (!trusted()) { call.reject("Untrusted video origin", "APP-ORIGIN"); return; }
            String id = call.getString("sessionId");
            if (pending != null || clip != null || id == null || !id.matches("[A-Za-z0-9-]{1,80}")) { call.reject("Video capture busy", "VIDEO-BUSY"); return; }
            pending = call; sessionId = id;
            if (getPermissionState("camera") != PermissionState.GRANTED || getPermissionState("microphone") != PermissionState.GRANTED) {
                requestPermissionForAliases(new String[]{"camera", "microphone"}, call, "permissionsResult");
            } else showCamera();
        });
    }

    @PermissionCallback private void permissionsResult(PluginCall call) {
        main.post(() -> {
            if (pending != call) return;
            if (getPermissionState("camera") != PermissionState.GRANTED || getPermissionState("microphone") != PermissionState.GRANTED) fail("VIDEO-ACCESS");
            else showCamera();
        });
    }

    private int dp(int value) { return Math.round(value * getContext().getResources().getDisplayMetrics().density); }

    private TextView control(String symbol, String description, int color) {
        TextView view = new TextView(getContext()); view.setText(symbol); view.setTextSize(29);
        view.setTextColor(Color.WHITE); view.setGravity(Gravity.CENTER); view.setContentDescription(description);
        android.graphics.drawable.GradientDrawable background = new android.graphics.drawable.GradientDrawable();
        background.setColor(color); background.setCornerRadius(dp(50)); view.setBackground(background); return view;
    }

    private void showCamera() {
        if (pending == null || !trusted() || getActivity().isFinishing()) { fail("VIDEO-CANCELLED"); return; }
        try {
            File directory = new File(getContext().getCacheDir(), "workforce-video");
            if (!directory.isDirectory() && !directory.mkdirs()) throw new java.io.IOException("No private storage");
            File[] old = directory.listFiles();
            if (old != null) for (File item : old) if (item.isFile() && item.lastModified() < System.currentTimeMillis() - 300000) item.delete();
            token = UUID.randomUUID().toString(); clip = new File(directory, token + ".mp4");
            dialog = new Dialog(getActivity(), android.R.style.Theme_Material_NoActionBar_Fullscreen);
            dialog.getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON | WindowManager.LayoutParams.FLAG_SECURE);
            FrameLayout root = new FrameLayout(getContext()); root.setBackgroundColor(Color.rgb(17, 28, 46));
            PreviewView preview = new PreviewView(getContext());
            preview.setImplementationMode(PreviewView.ImplementationMode.COMPATIBLE);
            preview.setScaleType(PreviewView.ScaleType.FIT_CENTER);
            root.addView(preview, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
            TextView cancel = control("×", "إلغاء الفيديو", 0x99202E45);
            FrameLayout.LayoutParams cancelLayout = new FrameLayout.LayoutParams(dp(52), dp(52), Gravity.TOP | Gravity.END);
            cancelLayout.setMargins(dp(20), dp(20), dp(20), dp(20)); root.addView(cancel, cancelLayout);
            cancel.setOnClickListener(view -> fail("VIDEO-CANCELLED"));
            TextView stop = control("■", "إيقاف الفيديو", 0xFFFF8500); stop.setEnabled(false);
            FrameLayout.LayoutParams stopLayout = new FrameLayout.LayoutParams(dp(82), dp(82), Gravity.BOTTOM | Gravity.CENTER_HORIZONTAL);
            stopLayout.bottomMargin = dp(35); root.addView(stop, stopLayout);
            stop.setOnClickListener(view -> { stop.setEnabled(false); if (recording != null) recording.stop(); });
            TextView time = control("00:00 / 01:00", "مدة الفيديو", 0x99202E45); time.setTextSize(16);
            FrameLayout.LayoutParams timeLayout = new FrameLayout.LayoutParams(dp(150), dp(40), Gravity.BOTTOM | Gravity.CENTER_HORIZONTAL);
            timeLayout.bottomMargin = dp(135); root.addView(time, timeLayout);
            dialog.setContentView(root); dialog.setOnCancelListener(value -> fail("VIDEO-CANCELLED"));
            dialog.setOnDismissListener(value -> { if (!closing && pending != null) fail("VIDEO-CANCELLED"); });
            dialog.show();
            beginCamera(preview, stop, time, sessionId);
        } catch (Exception ignored) { fail("VIDEO-CAPTURE"); }
    }

    @android.annotation.SuppressLint("MissingPermission")
    private void beginCamera(PreviewView view, TextView stop, TextView time, String expectedSession) {
        ListenableFuture<ProcessCameraProvider> future = ProcessCameraProvider.getInstance(getContext());
        future.addListener(() -> {
            if (pending == null || !expectedSession.equals(sessionId) || dialog == null) return;
            try {
                provider = future.get();
                CameraSelector camera = provider.hasCamera(CameraSelector.DEFAULT_BACK_CAMERA) ? CameraSelector.DEFAULT_BACK_CAMERA : CameraSelector.DEFAULT_FRONT_CAMERA;
                Preview preview = new Preview.Builder().build(); preview.setSurfaceProvider(view.getSurfaceProvider());
                Recorder recorder = new Recorder.Builder().setQualitySelector(QualitySelector.from(Quality.HD, FallbackStrategy.lowerQualityThan(Quality.HD)))
                    .setTargetVideoEncodingBitRate(2000000).build();
                VideoCapture<Recorder> capture = VideoCapture.withOutput(recorder);
                provider.bindToLifecycle(getActivity(), camera, preview, capture);
                FileOutputOptions options = new FileOutputOptions.Builder(clip).setFileSizeLimit(MAX_BYTES).setDurationLimitMillis(59000).build();
                recording = capture.getOutput().prepareRecording(getContext(), options).withAudioEnabled().start(ContextCompat.getMainExecutor(getContext()), event -> {
                    if (pending == null || !expectedSession.equals(sessionId)) return;
                    if (event instanceof VideoRecordEvent.Start) stop.setEnabled(true);
                    if (event instanceof VideoRecordEvent.Status) {
                        long seconds = event.getRecordingStats().getRecordedDurationNanos() / 1000000000;
                        time.setText(String.format(Locale.ROOT, "%02d:%02d / 01:00", seconds / 60, seconds % 60));
                    }
                    if (event instanceof VideoRecordEvent.Finalize) {
                        VideoRecordEvent.Finalize done = (VideoRecordEvent.Finalize)event;
                        recording = null;
                        if (done.hasError() && done.getError() != VideoRecordEvent.Finalize.ERROR_DURATION_LIMIT_REACHED && done.getError() != VideoRecordEvent.Finalize.ERROR_FILE_SIZE_LIMIT_REACHED) fail("VIDEO-CAPTURE");
                        else finish();
                    }
                });
            } catch (Exception ignored) { fail("VIDEO-CAPTURE"); }
        }, ContextCompat.getMainExecutor(getContext()));
    }

    private void closeCamera() {
        if (recording != null) { Recording previous = recording; recording = null; try { previous.close(); } catch (RuntimeException ignored) { } }
        if (provider != null) { ProcessCameraProvider previous = provider; provider = null; try { previous.unbindAll(); } catch (RuntimeException ignored) { } }
        if (dialog != null) { closing = true; try { dialog.dismiss(); } catch (RuntimeException ignored) { } dialog = null; closing = false; }
    }

    private void finish() {
        if (pending == null) return;
        if (!trusted() || clip == null || clip.length() <= 0 || clip.length() > MAX_BYTES) { fail("VIDEO-EMPTY"); return; }
        PluginCall call = pending; pending = null; closeCamera();
        JSObject result = new JSObject(); result.put("token", token); result.put("bytes", clip.length()); call.resolve(result);
        String completedToken = token;
        main.postDelayed(() -> { if (completedToken.equals(token) && pending == null) clearClip(); }, 300000);
    }

    private void clearClip() { if (clip != null) clip.delete(); clip = null; token = null; sessionId = null; }

    private void fail(String code) {
        PluginCall call = pending; pending = null;
        closeCamera(); clearClip();
        if (call != null) call.reject("Video capture unavailable", code);
    }

    @PluginMethod public void read(PluginCall call) {
        main.post(() -> {
            try {
                Integer offset = call.getInt("offset"); Integer length = call.getInt("length");
                if (!trusted() || pending != null || token == null || !token.equals(call.getString("token")) || clip == null || offset == null || length == null || offset < 0 || length < 1 || length > 262144 || (long)offset + length > clip.length()) throw new java.io.IOException("Invalid bounded read");
                byte[] bytes = new byte[length];
                try (RandomAccessFile file = new RandomAccessFile(clip, "r")) { file.seek(offset); file.readFully(bytes); }
                JSObject result = new JSObject(); result.put("base64", Base64.encodeToString(bytes, Base64.NO_WRAP)); call.resolve(result);
            } catch (Exception ignored) { call.reject("Video unavailable", "VIDEO-FILE"); }
        });
    }

    @PluginMethod public void release(PluginCall call) {
        main.post(() -> { if (trusted() && pending == null && token != null && token.equals(call.getString("token"))) clearClip(); call.resolve(); });
    }

    @PluginMethod public void cancel(PluginCall call) {
        main.post(() -> { if (trusted() && sessionId != null && sessionId.equals(call.getString("sessionId"))) fail("VIDEO-CANCELLED"); call.resolve(); });
    }

    @Override protected void handleOnPause() { main.post(() -> { if (dialog != null) fail("VIDEO-CANCELLED"); }); }
    @Override protected void handleOnDestroy() { main.post(() -> fail("VIDEO-CANCELLED")); }
}
