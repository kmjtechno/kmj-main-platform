//! KSLP customer device-transfer *public-key proof* contract.
//!
//! This verifies message-byte interoperability only. It cannot verify that a
//! machine hash was derived from real hardware, that the signing key is held
//! in a device keystore, or that a license/seat/customer is authorized.
//! Those are independently enforced by the issuer and signed native clients.
//! The feature stays default OFF until those product gates are attested.

use base64::{Engine as _, engine::general_purpose::URL_SAFE_NO_PAD};
use ed25519_dalek::{Signature, Verifier, VerifyingKey};

const INVALID: &str = "KSLP_TRANSFER_DEVICE_PROOF_INVALID";

/// Every field below is literal UTF-8 from the original transfer request.
/// No JSON canonicalization, case folding, normalizing or trailing newline.
#[derive(Debug, Clone, Copy)]
pub struct DeviceTransferProof<'a> {
    pub license_id: &'a str,
    pub server_identity: &'a str,
    pub machine_hash: &'a str,
    pub request_id: &'a str,
    pub challenge_id: &'a str,
    pub nonce: &'a str,
}

/// Construct exactly the transfer-specific bytes signed by the new device.
/// This is safe for native clients: it does not handle the private key.
pub fn binding_message(proof: &DeviceTransferProof<'_>) -> Result<String, &'static str> {
    let delimited = [
        proof.license_id,
        proof.server_identity,
        proof.request_id,
        proof.challenge_id,
        proof.nonce,
    ];
    if delimited
        .iter()
        .any(|field| field.is_empty() || field.len() > 256 || field.contains('|'))
        || proof.machine_hash.len() != 64
        || !proof
            .machine_hash
            .bytes()
            .all(|b| b.is_ascii_digit() || (b'a'..=b'f').contains(&b))
    {
        return Err(INVALID);
    }

    Ok(format!(
        "KSLP-DEVICE-TRANSFER-v1|{}|{}|{}|{}|{}|{}",
        proof.license_id,
        proof.server_identity,
        proof.machine_hash,
        proof.request_id,
        proof.challenge_id,
        proof.nonce
    ))
}

/// Verify both the single-use activation challenge and the *separate*
/// hash/request-bound transfer signature from the same Ed25519 public key.
///
/// Passing these checks never grants a seat or establishes customer rights.
pub fn verify_device_transfer_proofs(
    proof: &DeviceTransferProof<'_>,
    activation_signature_b64url: &str,
    transfer_signature_b64url: &str,
) -> Result<(), &'static str> {
    let id = proof
        .server_identity
        .strip_prefix("ed25519:")
        .ok_or(INVALID)?;
    if id.len() != 43 {
        return Err(INVALID);
    }
    let raw_key = URL_SAFE_NO_PAD.decode(id).map_err(|_| INVALID)?;
    if raw_key.len() != 32 || URL_SAFE_NO_PAD.encode(&raw_key) != id {
        return Err(INVALID);
    }
    let key_bytes: [u8; 32] = raw_key.try_into().map_err(|_| INVALID)?;
    let key = VerifyingKey::from_bytes(&key_bytes).map_err(|_| INVALID)?;

    let nonce = URL_SAFE_NO_PAD.decode(proof.nonce).map_err(|_| INVALID)?;
    if nonce.len() != 32 || URL_SAFE_NO_PAD.encode(&nonce) != proof.nonce {
        return Err(INVALID);
    }

    let activation = format!("KSLP-ACTIVATE-v1|{}|{}", proof.license_id, proof.nonce);
    let transfer = binding_message(proof)?;
    for (message, encoded_signature) in [
        (activation.as_bytes(), activation_signature_b64url),
        (transfer.as_bytes(), transfer_signature_b64url),
    ] {
        if encoded_signature.len() != 86 {
            return Err(INVALID);
        }
        let decoded = URL_SAFE_NO_PAD
            .decode(encoded_signature)
            .map_err(|_| INVALID)?;
        if decoded.len() != 64 || URL_SAFE_NO_PAD.encode(&decoded) != encoded_signature {
            return Err(INVALID);
        }
        let signature = Signature::from_slice(&decoded).map_err(|_| INVALID)?;
        key.verify(message, &signature).map_err(|_| INVALID)?;
    }
    Ok(())
}

#[cfg(test)]
mod tests {
    use super::*;
    use ed25519_dalek::{Signer, SigningKey};
    use serde_json::Value;

    const VECTOR: &str =
        include_str!("../../../apps/platform/tests/fixtures/kslp-device-transfer-v1.json");

    fn text<'a>(vector: &'a Value, key: &str) -> &'a str {
        vector[key]
            .as_str()
            .expect("test fixture must contain text")
    }

    #[test]
    fn rust_native_verifier_matches_php_and_independent_test_vector() {
        let v: Value = serde_json::from_str(VECTOR).unwrap();
        assert_eq!(
            text(&v, "purpose"),
            "NON_PRODUCTION_DETERMINISTIC_INTEROPERABILITY_TEST_ONLY"
        );

        let hex = text(&v, "seed_hex_test_only");
        assert_eq!(hex.len(), 64);
        let mut seed = [0_u8; 32];
        for (index, pair) in hex.as_bytes().chunks_exact(2).enumerate() {
            seed[index] = u8::from_str_radix(std::str::from_utf8(pair).unwrap(), 16).unwrap();
        }
        let signing_key = SigningKey::from_bytes(&seed);
        let public_identity = format!(
            "ed25519:{}",
            URL_SAFE_NO_PAD.encode(signing_key.verifying_key().to_bytes())
        );
        assert_eq!(text(&v, "server_identity"), public_identity);

        let request = DeviceTransferProof {
            license_id: text(&v, "license_id"),
            server_identity: text(&v, "server_identity"),
            machine_hash: text(&v, "machine_hash"),
            request_id: text(&v, "request_id"),
            challenge_id: text(&v, "challenge_id"),
            nonce: text(&v, "nonce"),
        };

        let activation = format!("KSLP-ACTIVATE-v1|{}|{}", request.license_id, request.nonce);
        let binding = binding_message(&request).unwrap();
        assert_eq!(activation, text(&v, "activation_message_utf8"));
        assert_eq!(binding, text(&v, "transfer_message_utf8"));
        assert_eq!(
            URL_SAFE_NO_PAD.encode(signing_key.sign(activation.as_bytes()).to_bytes()),
            text(&v, "activation_signature_base64url")
        );
        assert_eq!(
            URL_SAFE_NO_PAD.encode(signing_key.sign(binding.as_bytes()).to_bytes()),
            text(&v, "device_signature_base64url")
        );

        let activation_signature = text(&v, "activation_signature_base64url");
        let transfer_signature = text(&v, "device_signature_base64url");
        assert_eq!(
            verify_device_transfer_proofs(&request, activation_signature, transfer_signature),
            Ok(())
        );

        let foreign_hash = "c".repeat(64);
        let wrong_machine = DeviceTransferProof {
            machine_hash: &foreign_hash,
            ..request
        };
        assert_eq!(
            verify_device_transfer_proofs(&wrong_machine, activation_signature, transfer_signature),
            Err(INVALID)
        );

        let different_request = DeviceTransferProof {
            request_id: "87654321-1234-4123-8123-1234567890ac",
            ..request
        };
        assert_eq!(
            verify_device_transfer_proofs(
                &different_request,
                activation_signature,
                transfer_signature
            ),
            Err(INVALID)
        );
        assert_eq!(
            verify_device_transfer_proofs(&request, transfer_signature, activation_signature),
            Err(INVALID)
        );
    }
}
