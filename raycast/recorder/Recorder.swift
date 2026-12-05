// Listens to the microphone for the Raycast extension, which can't: Raycast
// runs extensions in Node, with no getUserMedia. The extension starts this,
// reads one JSON object per line from stdout, and writes "stop" to stdin.
//
//   {"type":"ready","device":"MacBook Pro Microphone"}
//   {"type":"frame","pcm":"<base64>","rms":0.031}   every 100 ms
//   {"type":"error","code":"permission","message":"…"}
//   {"type":"stopped"}
//
// Frames are 16 kHz mono 16-bit little-endian PCM, the format the realtime
// transcriber asks for (WhisperAiTranscriber::streamUrl). The extension keeps
// them, both to stream live and to upload the whole recording as WAV.
//
// Build: swiftc -O -swift-version 5 recorder/Recorder.swift -o assets/tefillin-recorder

import AVFoundation
import Foundation

let sampleRate = 16_000.0
let frameSamples = 1_600

setvbuf(stdout, nil, _IOLBF, 0)

func emit(_ message: [String: Any]) {
    guard let data = try? JSONSerialization.data(withJSONObject: message),
          let line = String(data: data, encoding: .utf8) else { return }
    print(line)
}

func fail(_ code: String, _ message: String) -> Never {
    emit(["type": "error", "code": code, "message": message])
    exit(1)
}

final class Recorder {
    private let engine = AVAudioEngine()
    private let output = AVAudioFormat(commonFormat: .pcmFormatInt16, sampleRate: sampleRate, channels: 1, interleaved: true)!
    private var converter: AVAudioConverter?
    private var pending = Data()
    private let queue = DispatchQueue(label: "recorder")

    func start() {
        let input = engine.inputNode
        let format = input.outputFormat(forBus: 0)

        guard format.sampleRate > 0, format.channelCount > 0 else {
            fail("no_microphone", "No microphone was found. Connect one, then try again.")
        }

        converter = AVAudioConverter(from: format, to: output)

        input.removeTap(onBus: 0)
        input.installTap(onBus: 0, bufferSize: 4_096, format: format) { [weak self] buffer, _ in
            self?.convert(buffer)
        }

        do {
            try engine.start()
        } catch {
            fail("not_responding", "Your microphone isn’t responding. Close any other app that’s using it, then try again.")
        }
    }

    /// Switching microphones, such as plugging in headphones, resets the engine.
    /// Listen to the new one, or report that the microphone was lost.
    func restart() {
        engine.stop()
        pending.removeAll()

        let format = engine.inputNode.outputFormat(forBus: 0)

        guard format.sampleRate > 0, format.channelCount > 0 else {
            fail("lost", "Your microphone disconnected, so recording stopped. Nothing has been graded.")
        }

        start()
    }

    func stop() {
        engine.inputNode.removeTap(onBus: 0)
        engine.stop()
        queue.sync {
            flush(final: true)
        }
        emit(["type": "stopped"])
        exit(0)
    }

    private func convert(_ buffer: AVAudioPCMBuffer) {
        guard let converter else { return }

        let capacity = AVAudioFrameCount(Double(buffer.frameLength) * sampleRate / buffer.format.sampleRate) + 32
        guard let converted = AVAudioPCMBuffer(pcmFormat: output, frameCapacity: capacity) else { return }

        var supplied = false
        var error: NSError?
        converter.convert(to: converted, error: &error) { _, status in
            if supplied {
                status.pointee = .noDataNow
                return nil
            }
            supplied = true
            status.pointee = .haveData
            return buffer
        }

        guard error == nil, converted.frameLength > 0, let samples = converted.int16ChannelData else { return }

        let bytes = Data(bytes: samples[0], count: Int(converted.frameLength) * 2)

        queue.async { [self] in
            pending.append(bytes)
            flush(final: false)
        }
    }

    /// Sends whole 100 ms frames, and on stopping whatever is left.
    private func flush(final: Bool) {
        let frameBytes = frameSamples * 2

        while pending.count >= frameBytes || (final && !pending.isEmpty) {
            let size = min(frameBytes, pending.count)
            let frame = pending.prefix(size)
            pending.removeFirst(size)
            emit(["type": "frame", "pcm": frame.base64EncodedString(), "rms": rms(frame)])
        }
    }

    private func rms(_ frame: Data) -> Double {
        frame.withUnsafeBytes { raw in
            let samples = raw.bindMemory(to: Int16.self)
            guard !samples.isEmpty else { return 0 }
            let sum = samples.reduce(0.0) { total, sample in
                let value = Double(sample) / 32_768
                return total + value * value
            }
            return (sum / Double(samples.count)).squareRoot()
        }
    }
}

func authorize(_ then: @escaping () -> Void) {
    let refused = "Tefillin can’t hear you yet. Allow Raycast to use the microphone in System Settings › Privacy & Security › Microphone, then try again."

    switch AVCaptureDevice.authorizationStatus(for: .audio) {
    case .authorized:
        then()
    case .notDetermined:
        AVCaptureDevice.requestAccess(for: .audio) { granted in
            DispatchQueue.main.async {
                if granted {
                    then()
                } else {
                    fail("permission", refused)
                }
            }
        }
    default:
        fail("permission", refused)
    }
}

let recorder = Recorder()

NotificationCenter.default.addObserver(forName: .AVAudioEngineConfigurationChange, object: nil, queue: .main) { _ in
    recorder.restart()
}

// "stop" ends the recording. So does the extension going away, which closes
// stdin, so the microphone is never left on.
let stdinReader = Thread {
    while let line = readLine() {
        if line.trimmingCharacters(in: .whitespaces) == "stop" {
            break
        }
    }
    DispatchQueue.main.async {
        recorder.stop()
    }
}

authorize {
    recorder.start()
    let device = AVCaptureDevice.default(for: .audio)?.localizedName ?? "Microphone"
    emit(["type": "ready", "device": device])
    stdinReader.start()
}

dispatchMain()
