
// MDRRMO Emergency Reporting System
// Emergency report submission with photo upload.

window.MDRRMO_API_URL =
    window.MDRRMO_API_URL ||
    "https://mdrrmo-api-6trw.onrender.com/api/incidents/create.php";

// Use a window property to avoid duplicate const declarations
// if this script is loaded more than once.
window.submitEmergencyReport = async function (formData) {
    try {
        const payload = new FormData();

        payload.append("emergency_type", formData.emergency_type);
        payload.append("description", formData.description);
        payload.append(
            "persons_affected",
            String(formData.persons_affected)
        );
        payload.append("latitude", String(formData.latitude));
        payload.append("longitude", String(formData.longitude));

        if (
            formData.gps_accuracy !== undefined &&
            formData.gps_accuracy !== null &&
            formData.gps_accuracy !== ""
        ) {
            payload.append(
                "gps_accuracy",
                String(formData.gps_accuracy)
            );
        }

        // Get the selected photo.
        let photo = formData.photo || null;

        // Accept either a File or an HTML file input element.
        if (
            photo &&
            typeof HTMLInputElement !== "undefined" &&
            photo instanceof HTMLInputElement
        ) {
            photo = photo.files?.[0] || null;
        }

        // Upload the image using the field name expected by create.php.
        if (photo instanceof File) {
            payload.append("photo", photo, photo.name);
        }

        const response = await fetch(window.MDRRMO_API_URL, {
            method: "POST",
            body: payload
        });

        const responseText = await response.text();

        let result;

        try {
            result = JSON.parse(responseText);
        } catch {
            throw new Error(
                "The API returned an invalid response. Check the Render logs."
            );
        }

        if (!response.ok || !result.success) {
            throw new Error(
                result.message || "Failed to submit emergency report."
            );
        }

        if (photo instanceof File && result.data?.has_photo !== true) {
            console.warn(
                "Report submitted, but the API did not confirm photo storage."
            );
        }

        alert("Emergency report submitted successfully!");

        return result;

    } catch (error) {
        console.error("Submission error:", error);

        alert(
            error.message ||
            "Unable to submit your report. Please try again."
        );

        throw error;
    }
};
