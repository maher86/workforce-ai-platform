"""Remove the unused vulnerable ImageMath capability from this private runtime.

Pillow13.1.0 is not released yet. CVE-2026-137940 is confined to native
ImageMath division/modulo. Tracking needs NumPy/OpenCV frames, not ImageMath.
The narrowly scoped audit exception is valid only after verify() succeeds.
"""
import importlib.util
import pathlib
import sys
from importlib.metadata import distribution


def verify():
    for name in ('PIL._imagingmath', 'PIL.ImageMath'):
        if importlib.util.find_spec(name) is not None:
            raise RuntimeError('unused_imagemath_capability_present')


def apply():
    if sys.platform != 'linux' or sys.prefix == sys.base_prefix:
        raise RuntimeError('isolated_linux_venv_required')
    package = distribution('pillow')
    if package.version != '13.0.0':
        raise RuntimeError('review_hardening_for_new_pillow_version')
    root = pathlib.Path(package.locate_file('PIL')).resolve(strict=True)
    if not root.is_relative_to(pathlib.Path(sys.prefix).resolve()):
        raise RuntimeError('isolated_package_required')
    candidates = [root / 'ImageMath.py', *root.glob('_imagingmath*.so')]
    for candidate in candidates:
        if candidate.exists():
            if candidate.is_symlink() or candidate.resolve().parent != root:
                raise RuntimeError('unexpected_package_path')
            candidate.unlink()
    # Compile caches cannot reintroduce the removed source/native module.
    cache = root / '__pycache__'
    if cache.is_dir():
        for candidate in cache.glob('ImageMath.*.pyc'):
            if candidate.is_symlink() or candidate.resolve().parent != cache.resolve():
                raise RuntimeError('unexpected_cache_path')
            candidate.unlink()
    importlib.invalidate_caches()
    verify()


if __name__ == '__main__':
    if sys.argv[1:] == ['--apply']:
        apply()
    elif sys.argv[1:] == ['--verify']:
        verify()
    else:
        raise RuntimeError('explicit_hardening_action_required')
