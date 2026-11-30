<template>
  <div>
    <div v-if="teilnehmer.namenszusatz || importDetails?.school_qualification_at_entry" class="mb-4 p-4 bg-slate-50 border rounded">
      <p v-if="teilnehmer.namenszusatz"><strong>Namenszusatz:</strong> {{ teilnehmer.namenszusatz }}</p>
      <p v-if="importDetails?.school_qualification_at_entry"><strong>Schulabschluss bei Übermittlung durch BA:</strong> {{ importDetails.school_qualification_at_entry }}<br><span class="text-sm">Quelle: {{ importDetails.source }}</span></p>
    </div>
    <button
      @click="saveStammdaten"
      :disabled="loadingSave"
      class="bg-zbb text-white px-4 mb-6 mt-4 py-2 rounded-md text-sm hover:bg-zbb/80 transition w-full"
    >
      ➕ Speichern
    </button>

    <div class="grid grid-cols-3 gap-4">
      <div>
        <label>Vorname</label>
        <input v-model="teilnehmer.vorname" class="input" />
      </div>

      <div>
        <label>Nachname</label>
        <input v-model="teilnehmer.nachname" class="input" />
      </div>

      <div>
        <label>Geschlecht</label>
        <select v-model="teilnehmer.geschlecht" class="input">
          <option value="m">m</option>
          <option value="w">w</option>
          <option value="d">divers</option>
        </select>


      </div>

      <div>
        <label>Geburtsdatum</label>
        <input type="date" v-model="form.geburtsdatum" class="input" />
      </div>



      <div v-if="schoolAssignments?.length > 1" class="col-span-3">
        <label for="stammdaten-schulzuordnung">Schulzuordnung</label>
        <select id="stammdaten-schulzuordnung" v-model="schoolAssignmentId" :disabled="loadingSave || schoolChanged" class="input">
          <option v-for="assignment in schoolAssignments" :key="assignment.id" :value="assignment.id">
            {{ assignment.schule?.name }} · {{ assignment.schuljahr }} · Teil {{ assignment.teil }} · Klasse {{ assignment.klasse }}
          </option>
        </select>
        <p v-if="schoolChanged" class="mt-1 text-sm text-gray-600">
          Speichere die Änderungen, um eine andere Schulzuordnung auszuwählen.
        </p>
      </div>

      <template v-if="schoolAssignment">
        <div>
          <label for="stammdaten-klasse">Klasse</label>
          <input id="stammdaten-klasse" v-model="form.klasse" maxlength="50" :disabled="loadingSave" class="input" />
        </div>
        <div>
          <label for="stammdaten-schuljahr">Schuljahr</label>
          <input id="stammdaten-schuljahr" v-model="form.schuljahr" maxlength="20" :disabled="loadingSave" class="input" />
        </div>
      </template>
      <p v-else-if="schoolAssignments" class="col-span-3 text-sm text-gray-600">
        Für dieses Projekt ist keine Schulzuordnung hinterlegt.
      </p>

      <div v-if="showCustomerNumber">
        <label for="stammdaten-kundennummer">Kundennummer</label>
        <input id="stammdaten-kundennummer" v-model="kundennummer" maxlength="255" class="input" />
      </div>

      <div class="md:col-span-3">
        <label>Bemerkungen</label>
        <textarea v-model="teilnehmer.bemerkungen" rows="2" class="input"></textarea>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
import Swal from "sweetalert2";
import dayjs from "dayjs";

const props = defineProps({
  teilnehmer: Object,
  importDetails: Object,
  schoolAssignments: { type: Array, default: null },
  showCustomerNumber: { type: Boolean, default: false },
});

const teilnehmer = ref(JSON.parse(JSON.stringify(props.teilnehmer)));
const kundennummer = ref(props.teilnehmer.sozialedaten?.kundennummer ?? "");
const schoolAssignmentId = ref(null);
const schoolAssignment = computed(() => props.schoolAssignments?.find(
  (assignment) => assignment.id === schoolAssignmentId.value,
));

const form = ref({
  geburtsdatum: teilnehmer.value.geburtsdatum
    ? dayjs(teilnehmer.value.geburtsdatum).format("YYYY-MM-DD")
    : "",
  klasse: "",
  schuljahr: "",
});
const loadingSave = ref(false);
const schoolChanged = computed(() => schoolAssignment.value && (
  form.value.klasse !== (schoolAssignment.value.klasse ?? "")
  || form.value.schuljahr !== (schoolAssignment.value.schuljahr ?? "")
));

watch(() => props.schoolAssignments, (assignments) => {
  if (!schoolAssignment.value) {
    schoolAssignmentId.value = assignments?.[0]?.id ?? null;
  }
}, { immediate: true });

watch(schoolAssignment, (assignment) => {
  form.value.klasse = assignment?.klasse ?? "";
  form.value.schuljahr = assignment?.schuljahr ?? "";
}, { immediate: true });

const saveStammdaten = () => {
  if (!teilnehmer.value.vorname || !teilnehmer.value.nachname) {
    Swal.fire({
      icon: "warning",
      title: "Pflichtfelder fehlen",
      text: "Bitte Vor- und Nachname eingeben.",
    });
    return;
  }

  loadingSave.value = true;

  const payload = {
    vorname: teilnehmer.value.vorname,
    nachname: teilnehmer.value.nachname,
    geschlecht: teilnehmer.value.geschlecht,
    geburtsdatum: form.value.geburtsdatum,
    bemerkungen: teilnehmer.value.bemerkungen,
    ...(props.showCustomerNumber ? { kundennummer: kundennummer.value } : {}),
    ...(schoolChanged.value ? {
      schulzuordnung: {
        id: schoolAssignmentId.value,
        klasse: form.value.klasse,
        schuljahr: form.value.schuljahr,
      },
    } : {}),
  };

  router.patch(route("teilnehmer.update", teilnehmer.value.id), payload, {
    preserveScroll: true,
    onSuccess: () => {
      Swal.fire({
        icon: "success",
        title: "Gespeichert!",
        text: "Die Stammdaten wurden erfolgreich aktualisiert.",
        timer: 1500,
        showConfirmButton: false,
      });
    },
    onError: (errors) => {
      Swal.fire({
        icon: "error",
        title: "Fehler",
        text: Object.values(errors)[0] ?? "Die Stammdaten konnten nicht gespeichert werden.",
      });
    },
    onFinish: () => (loadingSave.value = false),
  });
};
</script>

<style scoped>
.input {
  @apply mt-1 w-full border-gray-300 rounded-md shadow-sm focus:ring-zbbTrp focus:border-zbb text-sm;
}
</style>
