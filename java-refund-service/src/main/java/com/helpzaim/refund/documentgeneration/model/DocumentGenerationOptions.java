package com.helpzaim.refund.documentgeneration.model;

public record DocumentGenerationOptions(
        String signerName,
        byte[] signaturePng,
        byte[] passportPhotoImage,
        byte[] contractCopyImage
) {
    public static DocumentGenerationOptions empty() {
        return new DocumentGenerationOptions(null, null, null, null);
    }

    public boolean hasSignature() {
        return signaturePng != null && signaturePng.length > 0;
    }

    public boolean hasPassportPhoto() {
        return passportPhotoImage != null && passportPhotoImage.length > 0;
    }

    public boolean hasContractCopyImage() {
        return contractCopyImage != null && contractCopyImage.length > 0;
    }
}
