#!/usr/bin/env swift

import Foundation
import AppKit
import PDFKit

struct FileReport {
    let name: String
    let kind: String
    let pages: Int
    let nativeChars: Int
    let ocrChars: Int
    let ocrUnits: Int
    let status: String
    let note: String
}

enum IngestError: Error {
    case processFailed(String)
    case missingData(String)
}

func runProcess(_ executable: String, _ arguments: [String], input: Data? = nil) throws -> (stdout: Data, stderr: Data, code: Int32) {
    let process = Process()
    process.executableURL = URL(fileURLWithPath: executable)
    process.arguments = arguments

    let stdoutURL = safeTempURL(ext: "stdout")
    let stderrURL = safeTempURL(ext: "stderr")
    FileManager.default.createFile(atPath: stdoutURL.path, contents: nil)
    FileManager.default.createFile(atPath: stderrURL.path, contents: nil)

    let stdoutHandle = try FileHandle(forWritingTo: stdoutURL)
    let stderrHandle = try FileHandle(forWritingTo: stderrURL)
    process.standardOutput = stdoutHandle
    process.standardError = stderrHandle

    if let input {
        let stdinPipe = Pipe()
        process.standardInput = stdinPipe
        try process.run()
        stdinPipe.fileHandleForWriting.write(input)
        try stdinPipe.fileHandleForWriting.close()
    } else {
        try process.run()
    }

    process.waitUntilExit()

    try stdoutHandle.close()
    try stderrHandle.close()

    let stdoutData = (try? Data(contentsOf: stdoutURL)) ?? Data()
    let stderrData = (try? Data(contentsOf: stderrURL)) ?? Data()

    try? FileManager.default.removeItem(at: stdoutURL)
    try? FileManager.default.removeItem(at: stderrURL)

    return (
        stdout: stdoutData,
        stderr: stderrData,
        code: process.terminationStatus
    )
}

func trimmedString(_ data: Data) -> String {
    String(data: data, encoding: .utf8)?
        .replacingOccurrences(of: "\r\n", with: "\n")
        .replacingOccurrences(of: "\r", with: "\n")
        .trimmingCharacters(in: .whitespacesAndNewlines) ?? ""
}

func safeTempURL(ext: String) -> URL {
    FileManager.default.temporaryDirectory
        .appendingPathComponent("helpzaim-\(UUID().uuidString)")
        .appendingPathExtension(ext)
}

func pngData(from image: NSImage) -> Data? {
    guard let tiff = image.tiffRepresentation,
          let bitmap = NSBitmapImageRep(data: tiff) else {
        return nil
    }

    return bitmap.representation(using: .png, properties: [:])
}

func runOcr(at url: URL) -> String {
    let tesseractPath = ProcessInfo.processInfo.environment["TESSERACT_PATH"] ?? "/opt/homebrew/bin/tesseract"

    do {
        let rus = try runProcess(tesseractPath, [url.path, "stdout", "-l", "rus+eng", "--psm", "6"])
        let rusText = trimmedString(rus.stdout)
        if rus.code == 0, !rusText.isEmpty {
            return rusText
        }
    } catch {
    }

    do {
        let fallback = try runProcess(tesseractPath, [url.path, "stdout", "-l", "eng", "--psm", "6"])
        let fallbackText = trimmedString(fallback.stdout)
        if fallback.code == 0 {
            return fallbackText
        }
    } catch {
    }

    return ""
}

func ingestDocx(at url: URL) throws -> FileReport {
    var nativeChars = 0
    var ocrChars = 0
    var ocrUnits = 0

    let textutil = try runProcess("/usr/bin/textutil", ["-convert", "txt", "-stdout", url.path])
    let nativeText = trimmedString(textutil.stdout)
    nativeChars = nativeText.count

    let zipListing = try runProcess("/usr/bin/zipinfo", ["-1", url.path])
    guard zipListing.code == 0 else {
        throw IngestError.processFailed("zipinfo failed")
    }

    let entries = trimmedString(zipListing.stdout)
        .split(separator: "\n")
        .map(String.init)
        .filter { $0.hasPrefix("word/media/") }

    for entry in entries {
        let extracted = try runProcess("/usr/bin/unzip", ["-p", url.path, entry])
        guard extracted.code == 0, !extracted.stdout.isEmpty else {
            continue
        }

        let ext = URL(fileURLWithPath: entry).pathExtension.isEmpty ? "bin" : URL(fileURLWithPath: entry).pathExtension
        let tempURL = safeTempURL(ext: ext)
        try extracted.stdout.write(to: tempURL)
        defer { try? FileManager.default.removeItem(at: tempURL) }

        let ocrText = runOcr(at: tempURL)
        if !ocrText.isEmpty {
            ocrUnits += 1
            ocrChars += ocrText.count
        }
    }

    let status = (nativeChars > 0 || ocrChars > 0) ? "ok" : "empty"
    let note = entries.isEmpty ? "no-embedded-images" : "embedded-images=\(entries.count)"

    return FileReport(
        name: url.lastPathComponent,
        kind: "docx",
        pages: 0,
        nativeChars: nativeChars,
        ocrChars: ocrChars,
        ocrUnits: ocrUnits,
        status: status,
        note: note
    )
}

func ingestPdf(at url: URL) throws -> FileReport {
    guard let pdf = PDFDocument(url: url) else {
        throw IngestError.missingData("pdf-open-failed")
    }

    let pageCount = pdf.pageCount
    var nativeChars = 0
    var ocrChars = 0
    var ocrUnits = 0

    for index in 0..<pageCount {
        guard let page = pdf.page(at: index) else {
            continue
        }

        let native = page.string?
            .replacingOccurrences(of: "\r\n", with: "\n")
            .replacingOccurrences(of: "\r", with: "\n")
            .trimmingCharacters(in: .whitespacesAndNewlines) ?? ""

        if !native.isEmpty {
            nativeChars += native.count
        }

        let image = page.thumbnail(of: NSSize(width: 1800, height: 2400), for: .mediaBox)
        if let data = pngData(from: image) {
            let tempURL = safeTempURL(ext: "png")
            try data.write(to: tempURL)
            defer { try? FileManager.default.removeItem(at: tempURL) }

            let ocrText = runOcr(at: tempURL)
            if !ocrText.isEmpty {
                ocrUnits += 1
                ocrChars += ocrText.count
            }
        }
    }

    let status = (nativeChars > 0 || ocrChars > 0) ? "ok" : "empty"
    let note = "pages=\(pageCount)"

    return FileReport(
        name: url.lastPathComponent,
        kind: "pdf",
        pages: pageCount,
        nativeChars: nativeChars,
        ocrChars: ocrChars,
        ocrUnits: ocrUnits,
        status: status,
        note: note
    )
}

let arguments = CommandLine.arguments
guard arguments.count >= 2 else {
    fputs("Usage: contract_corpus_ingest.swift /absolute/path/to/folder\n", stderr)
    exit(1)
}

let folderURL = URL(fileURLWithPath: arguments[1], isDirectory: true)
let fm = FileManager.default

guard let enumerated = try? fm.contentsOfDirectory(at: folderURL, includingPropertiesForKeys: [.isRegularFileKey], options: [.skipsHiddenFiles]) else {
    fputs("Cannot open directory: \(folderURL.path)\n", stderr)
    exit(1)
}

let files = enumerated
    .filter { (try? $0.resourceValues(forKeys: [.isRegularFileKey]).isRegularFile) ?? false }
    .sorted { $0.lastPathComponent.localizedCaseInsensitiveCompare($1.lastPathComponent) == .orderedAscending }

var reports: [FileReport] = []
var failures: [(String, String)] = []

for file in files {
    let ext = file.pathExtension.lowercased()
    do {
        let report: FileReport
        switch ext {
        case "docx":
            report = try ingestDocx(at: file)
        case "pdf":
            report = try ingestPdf(at: file)
        default:
            report = FileReport(
                name: file.lastPathComponent,
                kind: ext.isEmpty ? "unknown" : ext,
                pages: 0,
                nativeChars: 0,
                ocrChars: 0,
                ocrUnits: 0,
                status: "skipped",
                note: "unsupported-extension"
            )
        }

        reports.append(report)
        print("\(report.status.uppercased())\t\(report.kind)\t\(report.name)\tnative=\(report.nativeChars)\tocr=\(report.ocrChars)\tocr_units=\(report.ocrUnits)\t\(report.note)")
    } catch {
        let message = String(describing: error)
        failures.append((file.lastPathComponent, message))
        print("FAIL\t\(ext)\t\(file.lastPathComponent)\t\(message)")
    }
}

let total = reports.count
let okCount = reports.filter { $0.status == "ok" }.count
let emptyCount = reports.filter { $0.status == "empty" }.count
let nativeTotal = reports.reduce(0) { $0 + $1.nativeChars }
let ocrTotal = reports.reduce(0) { $0 + $1.ocrChars }
let pdfPages = reports.reduce(0) { $0 + $1.pages }
let ocrUnitsTotal = reports.reduce(0) { $0 + $1.ocrUnits }

print("SUMMARY\ttotal=\(total)\tok=\(okCount)\tempty=\(emptyCount)\tfailures=\(failures.count)\tpdf_pages=\(pdfPages)\tnative_chars=\(nativeTotal)\tocr_chars=\(ocrTotal)\tocr_units=\(ocrUnitsTotal)")

if !failures.isEmpty {
    for failure in failures {
        print("ERROR\t\(failure.0)\t\(failure.1)")
    }
}
