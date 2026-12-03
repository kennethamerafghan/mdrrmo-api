
// Define the API URL only once.
// This also prevents errors if this script is loaded again.
window.MDRRMO_API_URL =
    window.MDRRMO_API_URL ||
    "https://mdrrmo-api-6trw.onrender.com/api/incidents/create.php";

const submitEmergencyReport = async (formData) => {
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

        // Optional incident photo
        if (formData.photo instanceof File) {
            payload.append("photo", formData.photo);
        }

        const response = await fetch(window.MDRRMO_API_URL, {
            method: "POST",
            body: payload
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(
                result.message ||
                "Failed to submit emergency report."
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
