"""Synthetic host-level tests. Never connect to a database or SSH server."""
import fcntl
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

REPO = Path(__file__).resolve().parents[2]
SHA = "a" * 40
IMAGE = "ghcr.io/maher86/workforce-ai-platform-{}@sha256:" + "a" * 64

class DeliveryTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="workforce-delivery-")
        self.root = Path(self.temp.name)
        self.directory = self.root / "production"
        self.directory.mkdir(mode=0o700)
        self.bin = self.root / "bin"
        self.bin.mkdir()
        self.log = self.root / "commands.jsonl"
        docker = self.bin / "docker"
        docker.write_text('''#!/usr/bin/env python3
import json,os,sys
args=sys.argv[1:]
with open(os.environ["COMMAND_LOG"],"a") as f: f.write(json.dumps(args)+"\\n")
if "inspect" in args:
 print("true" if ".State.Running" in " ".join(args) else os.environ["SOURCE_SHA"])
elif "ps" in args: print("synthetic-container")
if "pull" in args and os.environ.get("FAIL_PULL")=="1": sys.exit(1)
if "migrate" in args and os.environ.get("FAIL_MIGRATION")=="1": sys.exit(1)
if "-r" in args and os.environ.get("NONEMPTY_DATABASE")=="1": sys.exit(1)
''')
        docker.chmod(0o755)
        curl = self.bin / "curl"
        curl.write_text('#!/bin/sh\n[ "${FAIL_HEALTH:-0}" != 1 ]\n')
        curl.chmod(0o755)
        sleep = self.bin / "sleep"
        sleep.write_text('#!/bin/sh\nexit 0\n')
        sleep.chmod(0o755)
        self.hook = self.root / "backup-hook"
        self.hook.write_text('#!/bin/sh\n[ "${FAIL_BACKUP:-0}" != 1 ]\n')
        self.hook.chmod(0o700)
        self.private("stack.env", f"HTTP_PORT=18080\nPUBLIC_URL=https://app.synthetic.test\nENABLE_TRACKING=0\nALLOW_FIRST_DEPLOY=1\nBACKUP_HOOK={self.hook}\n")
        self.private("runtime.env", "APP_URL=https://app.synthetic.test\n")
        self.private("database.env", "POSTGRES_DB=synthetic\n")
        self.private("compose.yaml", "services: {}\n")
        self.env = dict(os.environ, PATH=f"{self.bin}:{os.environ['PATH']}", WORKFORCE_DEPLOY_ROOT=str(self.root), COMMAND_LOG=str(self.log), SOURCE_SHA=SHA)

        self.env.pop("SUDO_USER", None)

    def tearDown(self):
        self.temp.cleanup()

    def private(self, name, content):
        file = self.directory / name
        file.write_text(content)
        file.chmod(0o600)

    def manifest(self, revision="b" * 40):
        return f"APP_IMAGE={IMAGE.format('app')}\nWEB_IMAGE={IMAGE.format('web')}\nTRACKING_IMAGE=workforce-tracking-disabled:local\nSOURCE_REVISION={revision}\nRELEASE_VERSION=v0.1.0\n"

    def run_deploy(self, **changes):
        args = ["bash", str(REPO / "scripts/deploy-vps.sh"), "production", changes.pop("revision", SHA), changes.pop("app", IMAGE.format("app")), IMAGE.format("web"), changes.pop("tracking", "none"), "v1.0.0", changes.pop("intent", "deploy")]
        return subprocess.run(args, env=dict(self.env, **changes), capture_output=True, text=True)

    def commands(self):
        return [json.loads(line) for line in self.log.read_text().splitlines()] if self.log.exists() else []

    def test_success_records_release_and_does_not_touch_staging(self):
        staging = self.root / "staging"
        staging.mkdir()
        marker = staging / "unchanged"
        marker.write_text("independent environment")
        result = self.run_deploy()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn(f"SOURCE_REVISION={SHA}", (self.directory / "current.env").read_text())
        self.assertEqual(marker.read_text(), "independent environment")
        self.assertFalse(any("down" in cmd for cmd in self.commands()))
        self.assertFalse(any("key:generate" in cmd for cmd in self.commands()))

    def test_staging_ssh_account_cannot_deploy_production(self):
        self.assertNotEqual(self.run_deploy(SUDO_USER="workforce-staging").returncode, 0)
        self.assertEqual(self.commands(), [])

    def test_disabled_tracking_digest_is_pulled_before_revision_inspection_without_enabling_worker(self):
        tracking = IMAGE.format("tracking")
        result = self.run_deploy(tracking=tracking)
        self.assertEqual(result.returncode, 0, result.stderr)
        commands = self.commands()
        pull = commands.index(["pull", tracking])
        inspected = next(i for i, cmd in enumerate(commands) if "inspect" in cmd and tracking in cmd)
        self.assertLess(pull, inspected)
        self.assertFalse(any("tracking-worker" in cmd for cmd in commands if "up" in cmd))

    def test_mutable_image_refused_before_docker(self):
        self.assertNotEqual(self.run_deploy(app="ghcr.io/maher86/workforce-ai-platform-app:latest").returncode, 0)
        self.assertEqual(self.commands(), [])

    def test_untrusted_revision_refused(self):
        self.assertNotEqual(self.run_deploy(revision="$(touch invalid)").returncode, 0)
        self.assertEqual(self.commands(), [])

    def test_world_readable_secret_refused(self):
        (self.directory / "runtime.env").chmod(0o644)
        self.assertNotEqual(self.run_deploy().returncode, 0)
        self.assertEqual(self.commands(), [])

    def test_nonempty_unregistered_database_refused(self):
        self.assertNotEqual(self.run_deploy(NONEMPTY_DATABASE="1").returncode, 0)
        self.assertFalse(any("migrate" in cmd for cmd in self.commands()))
        self.assertFalse((self.directory / "current.env").exists())

    def test_backup_failure_does_not_migrate_or_replace_current(self):
        old = self.manifest()
        self.private("current.env", old)
        self.assertNotEqual(self.run_deploy(FAIL_BACKUP="1").returncode, 0)
        self.assertEqual((self.directory / "current.env").read_text(), old)
        self.assertFalse(any("migrate" in cmd for cmd in self.commands()))
        self.assertFalse((self.directory / "recovery-required").exists())

    def test_migration_failure_requires_recovery_preserves_last_good(self):
        old = self.manifest()
        self.private("current.env", old)
        self.assertNotEqual(self.run_deploy(FAIL_MIGRATION="1").returncode, 0)
        self.assertTrue((self.directory / "recovery-required").exists())
        self.assertEqual((self.directory / "current.env").read_text(), old)
        self.assertFalse(any("--force-recreate" in cmd for cmd in self.commands()))

    def test_health_failure_is_not_published_as_success(self):
        old = self.manifest()
        self.private("current.env", old)
        self.assertNotEqual(self.run_deploy(FAIL_HEALTH="1").returncode, 0)
        self.assertEqual((self.directory / "current.env").read_text(), old)
        self.assertTrue((self.directory / "recovery-required").exists())

    def test_environment_lock_prevents_parallel_deployment(self):
        with (self.directory / "deployment.lock").open("w") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            self.assertNotEqual(self.run_deploy().returncode, 0)
        self.assertEqual(self.commands(), [])

    def test_rollback_requires_exact_recorded_previous_release(self):
        self.private("current.env", self.manifest())
        self.private("previous.env", self.manifest("c" * 40))
        self.assertNotEqual(self.run_deploy(intent="rollback").returncode, 0)
        self.assertFalse(any("migrate" in cmd for cmd in self.commands()))

    def test_missing_backup_hook_refuses_deployment(self):
        self.hook.unlink()
        self.assertNotEqual(self.run_deploy().returncode, 0)
        self.assertEqual(self.commands(), [])

if __name__ == "__main__":
    unittest.main()
