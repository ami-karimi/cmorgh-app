# Local Android toolchain

Everything needed to build and run the Android client lives inside `.android-dev/`
(git-ignored). It was installed without `sudo`, without Homebrew and without
Android Studio, because this machine's sandbox only allows writes inside the
project directory.

## What is installed

| Tool | Version | Path |
|---|---|---|
| Temurin JDK | 17.0.21 | `.android-dev/jdk/Contents/Home` |
| Android SDK | API 35 | `.android-dev/sdk` |
| Platform tools (`adb`) | 37.0.1 | `.android-dev/sdk/platform-tools` |
| Build tools | 35.0.0, 34.0.0 | `.android-dev/sdk/build-tools` |
| Command-line tools | 12.0 | `.android-dev/sdk/cmdline-tools/latest` |
| Gradle | 8.9 | `.android-dev/gradle` |
| Emulator + system image | Android 15 (`google_apis`, x86_64) | `.android-dev/sdk/emulator` |
| AVD | `vpn_test` (Pixel 6, 1080x2400) | `.android-dev/home/.android/avd` |

## Usage

```bash
source .android-dev/env.sh      # JAVA_HOME, ANDROID_HOME, gradle, adb on PATH
./android-emulator.sh start     # boot the headless emulator, waits for boot
./android-emulator.sh status
./android-emulator.sh stop

cd mobile && ./gradlew assembleDebug
adb install -r app/build/outputs/apk/debug/app-debug.apk
```

## Why the env script is mandatory

Two environment variables are non-obvious and break the tools when unset:

1. **`HOME` must point inside the project.** `sdkmanager`, `adb` and the emulator
   all write to `$HOME/.android` and `$HOME/.gradle`. `$HOME` here is
   `/Users/mac`, which is **read-only** for the sandbox, so they abort with
   `Cannot mkdir '/Users/mac/.android': Operation not permitted`.
2. **`ANDROID_USER_HOME`** must match, otherwise licenses and AVDs are looked up
   in the read-only real home.

`sdkmanager` also requires the license files to exist in `$ANDROID_HOME/licenses`.
They were accepted once and are stored there.

## Verified

- A throwaway Kotlin/AGP 8.7.3 app built to a working `app-debug.apk` (794 KB).
- Emulator booted to Android 15 and `adb install` reported `Success`.

## Disk

`~8 GB` total (mostly the 5.6 GB SDK with the system image, 1.6 GB of
Gradle/AVD state). Safe to delete `.android-dev/` and re-run the install steps
if space is needed.
