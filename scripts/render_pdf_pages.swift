#!/usr/bin/env swift

import Foundation
import PDFKit

struct Arguments {
    let input: String
    let outputDirectory: String
    let maxPages: Int?
    let targetWidth: Int
}

enum ScriptError: Error {
    case invalidArguments
    case documentOpenFailed
    case pageExtractFailed(Int)
    case pageRenderFailed(Int)
}

func parseArguments() throws -> Arguments {
    let values = Array(CommandLine.arguments.dropFirst())
    var input: String?
    var outputDirectory: String?
    var maxPages: Int?
    var targetWidth = 2480

    var index = 0
    while index < values.count {
        let key = values[index]

        switch key {
        case "--input":
            index += 1
            if index < values.count { input = values[index] }
        case "--output-dir":
            index += 1
            if index < values.count { outputDirectory = values[index] }
        case "--max-pages":
            index += 1
            if index < values.count, let parsed = Int(values[index]), parsed > 0 {
                maxPages = parsed
            }
        case "--target-width":
            index += 1
            if index < values.count, let parsed = Int(values[index]), parsed > 0 {
                targetWidth = parsed
            }
        case "--scale":
            // Backward-compatible no-op. Kept for existing PHP caller flags.
            index += 1
        default:
            break
        }

        index += 1
    }

    guard let input, let outputDirectory else {
        throw ScriptError.invalidArguments
    }

    return Arguments(
        input: input,
        outputDirectory: outputDirectory,
        maxPages: maxPages,
        targetWidth: targetWidth
    )
}

func renderPages(arguments: Arguments) throws {
    let inputURL = URL(fileURLWithPath: arguments.input)

    guard let document = PDFDocument(url: inputURL) else {
        throw ScriptError.documentOpenFailed
    }

    let pageCount = arguments.maxPages.map { min(document.pageCount, $0) } ?? document.pageCount
    let fileManager = FileManager.default

    if !fileManager.fileExists(atPath: arguments.outputDirectory) {
        try fileManager.createDirectory(
            at: URL(fileURLWithPath: arguments.outputDirectory),
            withIntermediateDirectories: true
        )
    }

    for pageIndex in 0..<pageCount {
        guard let page = document.page(at: pageIndex) else {
            throw ScriptError.pageExtractFailed(pageIndex)
        }

        let single = PDFDocument()
        single.insert(page, at: 0)

        let baseName = String(format: "page-%03d", pageIndex + 1)
        let singlePagePdfURL = URL(fileURLWithPath: arguments.outputDirectory).appendingPathComponent(baseName + ".pdf")
        let outputPngURL = URL(fileURLWithPath: arguments.outputDirectory).appendingPathComponent(baseName + ".png")

        guard single.write(to: singlePagePdfURL) else {
            throw ScriptError.pageExtractFailed(pageIndex)
        }

        let process = Process()
        process.executableURL = URL(fileURLWithPath: "/usr/bin/sips")
        process.arguments = [
            "-s", "format", "png",
            "--resampleWidth", String(arguments.targetWidth),
            singlePagePdfURL.path,
            "--out", outputPngURL.path
        ]
        process.standardOutput = FileHandle.nullDevice
        process.standardError = FileHandle.nullDevice
        try process.run()
        process.waitUntilExit()

        try? fileManager.removeItem(at: singlePagePdfURL)

        if process.terminationStatus != 0 || !fileManager.fileExists(atPath: outputPngURL.path) {
            throw ScriptError.pageRenderFailed(pageIndex)
        }
    }
}

do {
    let arguments = try parseArguments()
    try renderPages(arguments: arguments)
} catch {
    fputs("PDF render failed: \\(error)\n", stderr)
    exit(1)
}

