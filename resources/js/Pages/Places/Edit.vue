<template>
    <app-layout>
        <template #header>
            <edit-page-header
                :title="place ? place.name : 'Add RE Hub entry'"
                :description="place ? 'Update this place of interest or school speaker.' : 'Add a place of interest or school speaker to RE Hubs.'"
                :back-href="returnTo"
                back-label="Back to RE Hubs">
                <template #status>
                    <span v-if="formLive" class="bg-green-100 text-green-800 text-xs px-2 py-1 rounded-full">Live</span>
                    <span v-else class="bg-yellow-100 text-yellow-800 text-xs px-2 py-1 rounded-full">Draft</span>
                    <span v-if="spreadsheetFlag" class="bg-red-100 text-red-700 text-xs px-2 py-1 rounded-full"
                          title="Status from the RE Hubs spreadsheet">Spreadsheet: {{ spreadsheetFlag }}</span>
                </template>
            </edit-page-header>
        </template>

        <div class="max-w-7xl mx-auto py-10 sm:px-6 lg:px-8">
            <jet-form-section sticky-actions @submitted="save">
                <template #title>RE Hub entry</template>
                <template #description>
                    Entries marked live appear in the RE Hubs search on the NASACRE website. Leave an entry as a draft until its details are confirmed.
                </template>

                <template #form>
                    <!-- Status and type -->
                    <div class="col-span-6 border-b border-gray-200 pb-2">
                        <h3 class="font-semibold text-gray-800">Status and type</h3>
                    </div>
                    <div class="col-span-6">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="flex items-start">
                                    <input v-model="formLive" type="checkbox" class="form-checkbox mt-1" />
                                    <span class="ml-2">
                                        <span class="block text-sm font-medium text-gray-700">Live on website</span>
                                        <span class="block text-xs text-gray-500">Untick to keep this entry as a draft.</span>
                                    </span>
                                </label>
                            </div>
                            <div>
                                <jet-label value="Entry type" />
                                <div class="mt-2 flex flex-wrap text-sm text-gray-700">
                                    <label class="flex items-center mr-6">
                                        <input v-model="form.is_place_of_interest" type="checkbox" class="form-checkbox" />
                                        <span class="ml-2">Place of interest</span>
                                    </label>
                                    <label class="flex items-center">
                                        <input v-model="form.is_school_speaker" type="checkbox" class="form-checkbox" />
                                        <span class="ml-2">School speaker</span>
                                    </label>
                                </div>
                                <jet-input-error :message="form.error('is_place_of_interest') || form.error('is_school_speaker')" class="mt-2" />
                            </div>
                        </div>
                    </div>

                    <!-- Entry details -->
                    <div class="col-span-6 border-b border-gray-200 pb-2 mt-2">
                        <h3 class="font-semibold text-gray-800">Entry details</h3>
                    </div>
                    <div class="col-span-6">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <jet-label for="place-name" value="Entry name" />
                                <jet-input id="place-name" v-model="form.name" class="mt-1 block w-full" />
                                <p class="mt-1 text-xs text-gray-500">The place of interest, or the speaker's name if there is no place.</p>
                                <jet-input-error :message="form.error('name')" class="mt-2" />
                            </div>
                            <div>
                                <jet-label for="religion" value="Religion or belief" />
                                <select id="religion" v-model="form.religion_id" class="form-select mt-1 block w-full rounded-md shadow-sm">
                                    <option value="">No religion selected</option>
                                    <option v-for="religion in religions" :key="religion.id" :value="religion.id">{{ religion.name }}</option>
                                </select>
                                <jet-input-error :message="form.error('religion_id')" class="mt-2" />
                            </div>
                            <div>
                                <jet-label for="website" value="Website" />
                                <jet-input id="website" v-model="form.website" class="mt-1 block w-full" />
                                <jet-input-error :message="form.error('website')" class="mt-2" />
                            </div>
                            <div class="md:col-span-2">
                                <jet-label value="Regions" />
                                <div class="mt-2 grid md:grid-cols-2 gap-2 max-h-64 overflow-y-auto border border-gray-200 rounded-md p-3">
                                    <label v-for="option in regions" :key="option.id" class="flex items-center text-sm text-gray-700">
                                        <input v-model="form.region_ids" :value="option.id" type="checkbox" class="form-checkbox" />
                                        <span class="ml-2">{{ option.title }}</span>
                                    </label>
                                </div>
                                <jet-input-error :message="form.error('region_ids')" class="mt-2" />
                            </div>
                        </div>
                    </div>

                    <!-- Contact -->
                    <div class="col-span-6 border-b border-gray-200 pb-2 mt-2">
                        <h3 class="font-semibold text-gray-800">Contact</h3>
                    </div>
                    <div class="col-span-6">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <jet-label for="contact-name" value="Contact name" />
                                <jet-input id="contact-name" v-model="form.contact_name" class="mt-1 block w-full" />
                                <jet-input-error :message="form.error('contact_name')" class="mt-2" />
                            </div>
                            <div>
                                <jet-label for="phone" value="Phone" />
                                <jet-input id="phone" v-model="form.phone" class="mt-1 block w-full" />
                                <jet-input-error :message="form.error('phone')" class="mt-2" />
                            </div>
                            <div>
                                <jet-label for="organisation-email" value="Organisation email" />
                                <jet-input id="organisation-email" v-model="form.organisation_email" type="email" class="mt-1 block w-full" />
                                <jet-input-error :message="form.error('organisation_email')" class="mt-2" />
                            </div>
                            <div>
                                <jet-label for="personal-email" value="Personal email" />
                                <jet-input id="personal-email" v-model="form.personal_email" type="email" class="mt-1 block w-full" />
                                <jet-input-error :message="form.error('personal_email')" class="mt-2" />
                            </div>
                        </div>
                    </div>

                    <!-- Speaking and notes -->
                    <div class="col-span-6 border-b border-gray-200 pb-2 mt-2">
                        <h3 class="font-semibold text-gray-800">Speaking and notes</h3>
                    </div>
                    <div class="col-span-6">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <jet-label for="last-training" value="Most recent training" />
                                <jet-input id="last-training" v-model="form.last_training" class="mt-1 block w-full" />
                                <jet-input-error :message="form.error('last_training')" class="mt-2" />
                            </div>
                            <div>
                                <jet-label for="charge" value="Charge to speak" />
                                <jet-input id="charge" v-model="form.charge_to_speak" class="mt-1 block w-full" />
                                <jet-input-error :message="form.error('charge_to_speak')" class="mt-2" />
                            </div>
                            <div class="md:col-span-2">
                                <jet-label for="notes" value="Notes" />
                                <textarea id="notes" v-model="form.notes" rows="5" class="form-textarea mt-1 block w-full rounded-md shadow-sm"></textarea>
                                <jet-input-error :message="form.error('notes')" class="mt-2" />
                            </div>
                        </div>
                    </div>
                </template>

                <template #actions>
                    <inertia-link :href="returnTo" class="mr-4 text-sm text-gray-600 hover:text-gray-900">Cancel</inertia-link>
                    <jet-button :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                        {{ place ? 'Save changes' : 'Add entry' }}
                    </jet-button>
                </template>
            </jet-form-section>
        </div>
    </app-layout>
</template>

<script>
import AppLayout from './../../Layouts/AppLayout'
import EditPageHeader from './../../Components/EditPageHeader'
import JetButton from './../../Jetstream/Button'
import JetFormSection from './../../Jetstream/FormSection'
import JetInput from './../../Jetstream/Input'
import JetInputError from './../../Jetstream/InputError'
import JetLabel from './../../Jetstream/Label'
import WarnsUnsavedChanges from './../../Mixins/WarnsUnsavedChanges'

const fields = [
    'name', 'is_place_of_interest', 'is_school_speaker', 'religion_id', 'contact_name', 'organisation_email',
    'personal_email', 'phone', 'website', 'last_training', 'charge_to_speak', 'notes', 'do_not_list', 'region_ids',
]

const blank = {
    name: '', is_place_of_interest: false, is_school_speaker: false, religion_id: '', contact_name: '',
    organisation_email: '', personal_email: '', phone: '', website: '', last_training: '', charge_to_speak: '',
    notes: '', do_not_list: false, region_ids: [],
}

export default {
    props: ['place', 'regions', 'religions', 'returnTo'],
    components: { AppLayout, EditPageHeader, JetButton, JetFormSection, JetInput, JetInputError, JetLabel },
    mixins: [WarnsUnsavedChanges],
    data() {
        const values = { return_to: this.returnTo }
        fields.forEach(key => {
            const value = this.place ? this.place[key] : blank[key]
            values[key] = value === null || value === undefined ? blank[key] : value
        })

        return {
            form: this.$inertia.form(values, { bag: 'placeForm', resetOnSuccess: false }),
        }
    },
    computed: {
        formLive: {
            get() {
                return !this.form.do_not_list
            },
            set(value) {
                this.form.do_not_list = !value
            },
        },
        spreadsheetFlag() {
            const value = ((this.place && this.place.spreadsheet_status) || '').trim()
            return !this.form.do_not_list || !value || value.toLowerCase() === 'add' ? '' : value.toUpperCase()
        },
    },
    methods: {
        save() {
            this.submitWithoutUnsavedWarning(() => this.place
                ? this.form.put('/places/' + this.place.id)
                : this.form.post('/places'))
        },
    },
}
</script>
