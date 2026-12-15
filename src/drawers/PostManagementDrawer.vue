<template>
    <k-drawer v-bind="$props">
        <div class="indieconnector-response-drawer">
            <k-box theme="text">
                <k-text v-html="post.postContent" />
            </k-box>

            <div class="data-table">
                <div v-if="isLoading">Loading</div>
                <div v-else>
                    <k-table
                        :columns="{
                            avatar: { label: 'Avatar', type: 'html', width: '60px' },
                            name: { label: 'User', type: 'text' },
                            responseContent: { label: 'Reponse', type: 'html' },
                        }"
                        :index="false"
                        :rows="responseList"
                        empty="No responses found"
                    >
                        <template #options="{ row }">
                            <k-options-dropdown :options="dropdownOptions(row)" />
                        </template>
                    </k-table>
                </div>

                <div class="actions">
                    <k-button
                        key="stop"
                        theme="red"
                        variant="filled"
                        icon="cancel"
                        v-if="this.isPaused === false"
                        @click="() => this.pauseCollection()"
                    >
                        Stop collecting responses
                    </k-button>
                    <k-button
                        key="continue"
                        theme="green"
                        variant="filled"
                        icon="play"
                        v-else
                        @click="resumeCollection"
                    >
                        Resume collecting responses
                    </k-button>
                </div>
            </div>
        </div>
    </k-drawer>
</template>

<script>
export default {
    mixins: ['drawer'],
    props: {
        post: {
            type: Object,
            default: {},
        },
    },
    data() {
        this.getResponses()
        return {
            isSending: false,
            isLoading: true,
            responses: [],
        }
    },
    computed: {
        responseList() {
            return this.responses.map(resp => {
                const responseContent =
                    resp.response_content !== '' ? resp.response_content : this.renderResponseType(resp.response_type)
                return {
                    responseId: resp.id,
                    externalId: resp.external_id,
                    responseContent: this.$helper.string.stripHTML(responseContent),
                    responseType: resp.response_type,
                    avatar: this.$h(
                        `<img src="${resp.source_avatar}" alt="${resp.source_name}" title="${resp.source_name}" class="user-avatar" />`
                    ),
                    name: `${resp.source_name} (${resp.source_handle})`,
                    profileUrl: resp.source_profile_url,
                    postService: this.post.postService,
                }
            })
        },
        isPaused() {
            return this.post.active == 0
        },
    },

    mounted() {
        this.getResponses()
    },
    methods: {
        dropdownOptions(row) {
            const entries = [
                {
                    label: `Show on ${row.postService}`,
                    icon: 'open',
                    link: row.profileUrl,
                    target: '_blank',
                },
                '-',
                {
                    label: 'Mute response',
                    icon: 'hidden',
                    click: () => panel.dialog.open(`icMuteResponse/${row.responseId}`),
                },
                {
                    label: 'Block user',
                    icon: 'cancel',
                    click: () =>
                        panel.dialog.open(`icBlockProfile`, {
                            query: {
                                profileUrl: row.profileUrl,
                            },
                        }),
                },
            ]

            return entries
        },
        getResponses() {
            panel.api.get(`indieconnector/responses/drawer/${this.post.id}`).then(response => {
                this.responses = response
                this.isLoading = false
            })
        },
        pauseCollection() {
            panel.api
                .post(`indieconnector/responses/togglePause`, {
                    postId: this.post.id,
                    activeState: false,
                })
                .then(_response => {
                    this.post.active = 0
                })
        },
        resumeCollection() {
            panel.api
                .post(`indieconnector/responses/togglePause`, {
                    postId: this.post.id,
                    activeState: true,
                })
                .then(_response => {
                    this.post.active = 1
                })
        },
        renderResponseType(type) {
            switch (type) {
                case 'like-of':
                    return 'like'
                case 'mention-of':
                    return 'mention'
                case 'in-reply-to':
                    return 'reply'
                case 'repost-of':
                    return 'repost'
                default:
                    return ''
            }
        },
    },
}
</script>

<style lang="css">
.indieconnector-response-drawer {
    .user-avatar {
        width: 40px;
        border-radius: var(--rounded-md);
    }

    .data-table {
        margin-top: var(--spacing-8);
    }
}
</style>
